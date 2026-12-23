# Installing FilesDrive on a Linux production server

Follow the steps in order. Replace these with your own values:

| In this guide | Replace with |
|---|---|
| `/var/www/sargam` | The project folder on the server |
| `www-data` | The user PHP runs as (`www-data` on Ubuntu/Debian, usually `apache` or `nginx` on RHEL/Rocky/AlmaLinux) |
| `8.2` | The server's PHP version (8.2 or later) |

No new Composer or npm packages are needed.

## 1. Install the tools

| Tool | Used for | Without it |
|---|---|---|
| qpdf | Checking PDFs | PDFs are stored without compression |
| Ghostscript | Reducing images inside PDFs | Scanned PDFs barely shrink |
| ImageMagick | JPG, WebP, TIFF, GIF | These images are stored without compression |
| pngquant | Reducing PNG size | PNGs shrink only a little |
| optipng | Lossless PNG compression | PNGs that pngquant cannot reduce are stored as they are |

A missing tool never stops an upload. The original file is stored instead.

Ubuntu/Debian:

```bash
sudo apt-get update
sudo apt-get install -y qpdf ghostscript imagemagick pngquant optipng
```

RHEL/Rocky/AlmaLinux (some of these packages come from the EPEL repository; on RHEL itself, enable EPEL by following its own instructions):

```bash
sudo dnf install -y epel-release
sudo dnf install -y qpdf ghostscript ImageMagick pngquant optipng
```

Find where each one was installed. You need these paths in step 3:

```bash
command -v qpdf gs pngquant optipng magick convert
```

**ImageMagick version:** version 7 has the `magick` command. Many Linux releases still ship version 6, which has only `convert`. If `magick` is not listed, use the path of `convert` in step 3. JPG, WebP, TIFF and GIF use the same options in both; BMP and other rare formats are then stored without compression.

## 2. Check PHP

FilesDrive needs the `zlib` and `fileinfo` extensions, and must be allowed to start other programs:

```bash
php -m | grep -E '^(zlib|fileinfo)$'
php -i | grep -E '^(disable_functions|open_basedir|Loaded Configuration File)'
```

- Both extensions must be listed.
- `disable_functions` must not contain `proc_open`, `proc_get_status`, `proc_terminate` or `proc_close`.
- If `open_basedir` is set, it must include the folder holding the tools, usually `/usr/bin`.

These commands show the command-line settings. The website uses its own `php.ini`, for example `/etc/php/8.2/fpm/php.ini` (PHP-FPM) or `/etc/php/8.2/apache2/php.ini` (Apache module) on Ubuntu/Debian, so check the same settings there. In that file, also set:

```ini
upload_max_filesize = 16M
post_max_size = 20M
```

Keep higher values if they are already set. Files are sent in 8 MB pieces, so these limits do not need to match the 4 GB file limit.

## 3. Add the settings to `.env`

Use the paths found in step 1. Give full paths: PHP-FPM often has no `PATH`, so it cannot find a tool by name alone.

```dotenv
FILESDRIVE_QPDF_BINARY=/usr/bin/qpdf
FILESDRIVE_GHOSTSCRIPT_BINARY=/usr/bin/gs
FILESDRIVE_PNGQUANT_BINARY=/usr/bin/pngquant
FILESDRIVE_OPTIPNG_BINARY=/usr/bin/optipng
# ImageMagick 7. For version 6 use /usr/bin/convert
FILESDRIVE_IMAGEMAGICK_BINARY=/usr/bin/magick

# /ebook keeps scans readable; /screen is smaller but can be hard to read
FILESDRIVE_PDF_PRESET=/ebook
FILESDRIVE_IMAGE_QUALITY=65
FILESDRIVE_IMAGE_MAX_DIMENSION=2560
FILESDRIVE_PNG_QUALITY_MIN=70
FILESDRIVE_PNG_QUALITY_MAX=85
# Seconds allowed for compressing one file; after that the original is stored
FILESDRIVE_OPTIMIZER_TIMEOUT=50
```

Do not copy the Windows paths from a development `.env`.

## 4. Set the web server timeouts

After the last piece arrives, the server joins the file and compresses it in one request. Allow 300 seconds, or longer if people upload files of several GB.

**nginx**, in the site's `server` block:

```nginx
client_max_body_size 20M;
```

and in the `location` block that passes PHP to PHP-FPM:

```nginx
fastcgi_read_timeout 300s;
```

**Apache with PHP-FPM**, in the site's `VirtualHost`:

```apache
ProxyTimeout 300
```

**PHP-FPM**, in the pool file, for example `/etc/php/8.2/fpm/pool.d/www.conf`. If `request_terminate_timeout` is set to anything other than `0`, raise it to match:

```ini
request_terminate_timeout = 300
```

A load balancer or proxy in front of the server needs the same timeout.

## 5. Check disk space and folder permissions

Files are stored in `storage/app/private`, outside the public folder. While a file is uploading, the server needs about four times its size free: about 16 GB for a 4 GB file.

```bash
cd /var/www/sargam
df -h storage
sudo mkdir -p storage/app/private
sudo chown -R www-data:www-data storage/app/private
sudo chmod -R u+rwX,go-rwx storage/app/private
```

This folder may also hold private files of other modules. If another user, such as a backup account, needs to read it, adjust the last command.

Include `storage/app/private` in the server backups. When a file is compressed, the original is not kept.

## 6. Turn the module on and update the database

Back up the database first. Deploy the code, then make sure `modules_statuses.json` in the project folder contains this line, keeping the lines for the other modules:

```json
"FilesDrive": true
```

Then run:

```bash
cd /var/www/sargam
composer dump-autoload -o
php artisan optimize:clear
php artisan migrate --force --path=Modules/FilesDrive/Database/Migrations
php artisan db:seed --force --class="Modules\FilesDrive\Database\Seeders\FilesDriveDatabaseSeeder"
```

If your deployment normally caches the configuration, run `php artisan config:cache` afterwards as usual.

## 7. Assign the permissions

Nobody can open FilesDrive until this is done, administrators included. Assign these to the right roles in Sargam:

| Permission | Allows |
|---|---|
| `file-drive.view_files` | Opening FilesDrive, viewing and downloading. Everyone who uses it needs this. |
| `file-drive.upload_files` | Uploading files |
| `file-drive.manage_files` | Deleting files, and adding, editing and deleting categories |

The page address is `/file-drive`.

## 8. Check the scheduler

An hourly job deletes uploads that were never finished. It needs Laravel's scheduler, which Sargam already uses for other jobs. Check that it is set up:

```bash
sudo crontab -l -u www-data
```

If there is no `schedule:run` line, first make sure it is not set up under another user or as a system service. If it is not set up anywhere, add it with `sudo crontab -e -u www-data`:

```cron
* * * * * cd /var/www/sargam && php artisan schedule:run >> /dev/null 2>&1
```

No queue worker is needed.

## 9. Restart the services

Test the web server configuration, then restart. Run only the lines for the software on your server:

```bash
# nginx
sudo nginx -t && sudo systemctl reload nginx
# Apache (the service is called httpd on RHEL/Rocky/AlmaLinux)
sudo apachectl configtest && sudo systemctl restart apache2
# PHP-FPM (the service is called php-fpm on RHEL/Rocky/AlmaLinux)
sudo systemctl restart php8.2-fpm
```

## 10. Test it

Check that PHP can find every tool. Each line should end in `OK`:

```bash
cd /var/www/sargam
sudo -u www-data php artisan tinker --execute='foreach (["qpdf", "ghostscript", "imagemagick", "pngquant", "optipng"] as $tool) { $path = config("filesdrive.optimizer.".$tool); echo $tool, " ", $path, " ", is_executable($path) ? "OK" : "NOT FOUND", PHP_EOL; }'
php artisan schedule:list | grep filesdrive
```

Then, in the browser:

1. Open `/file-drive` and add a category.
2. Upload a scanned PDF, a JPG photo and a PNG. The upload screen shows the size before and after.
3. View and download each file, then delete them.
4. Log in as a user without the permissions and confirm that `/file-drive` is refused.

## If something goes wrong

| What you see | What to check |
|---|---|
| 403 on `/file-drive` | The role does not have `file-drive.view_files` (step 7) |
| 404 on `/file-drive` | The module is off (step 6), or an old cache: run `php artisan optimize:clear` |
| "A required local optimizer is not installed" | The path in `.env` is wrong (step 3), then run `php artisan optimize:clear` |
| "Ghostscript is not installed" | Same, for `FILESDRIVE_GHOSTSCRIPT_BINARY` |
| "Optimization took too long" | The original was stored. To compress larger files, raise `FILESDRIVE_OPTIMIZER_TIMEOUT` and keep it well below the timeouts in step 4 |
| Upload fails at "Verifying" with 502 or 504 | Raise the timeouts in step 4 |
| Error 413 while uploading | Raise `client_max_body_size` in nginx (step 4) |
| "There is not enough free storage space" | Free some disk space (step 5) |
| "Permission denied" in the log | Folder ownership (step 5). With SELinux on, also check that PHP may write to `storage` |
| A large image is not compressed | ImageMagick's own limits in `/etc/ImageMagick-6/policy.xml` or `/etc/ImageMagick-7/policy.xml` |

Errors are written to `storage/logs`.
