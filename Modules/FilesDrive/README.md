# FilesDrive

To set up a Linux production server, follow [INSTALL-LINUX.md](INSTALL-LINUX.md).

## Permissions

| Permission | Allows |
|---|---|
| `file-drive.view_files` | Opening FilesDrive, and viewing and downloading files. Every user of the module needs it. |
| `file-drive.upload_files` | Uploading files |
| `file-drive.manage_files` | Deleting files, and adding, editing and deleting categories |

Create them once per environment, then assign them to roles. Nobody has access until they are assigned, administrators included:

```bash
php artisan db:seed --class="Modules\FilesDrive\Database\Seeders\FilesDriveDatabaseSeeder"
```

## Cleanup

`filesdrive:prune-uploads` runs hourly through Laravel's scheduler, so the server needs the usual `php artisan schedule:run` cron entry. It deletes uploads abandoned for 24 hours and their temporary files.

## File optimization

PDFs and images skip the browser-side GZIP size scan. FilesDrive uses Ghostscript for unsigned PDFs when available, with the `/ebook` preset (150 dpi images) by default, then validates the output with qpdf and checks that the page count is unchanged. `FILESDRIVE_PDF_PRESET=/screen` compresses more but reduces images to 72 dpi, which can make scans hard to read. qpdf remains the PDF fallback and only recompresses losslessly, so scanned PDFs barely shrink without Ghostscript. JPEG, WebP, and TIFF are re-encoded at quality 65 by default, with large images resized so neither dimension exceeds 2560 pixels. PNG uses pngquant quality 70-85; when pngquant is missing or cannot keep that quality, PNG is only compressed losslessly with optipng. The JPEG, WebP, TIFF and pngquant settings are lossy and can change colors, metadata, and dimensions. Animated PNG and WebP files are kept as they are. An optimized output replaces the uploaded bytes only when it validates and is smaller. Signed PDFs and unsupported image formats are preserved unchanged. Already optimized files may not shrink.

Install these local command-line tools on every application server and make them available on the PHP worker's `PATH`:

- `qpdf` for unsigned PDF validation and optimization
- Ghostscript for PDF image downsampling (optional, but scanned PDFs need it to shrink)
- `pngquant` and `optipng` for PNG
- ImageMagick 7 (`magick`) for JPEG, WebP, TIFF, GIF, and other raster formats. With version 6, set `FILESDRIVE_IMAGEMAGICK_BINARY` to `convert`

On Debian/Ubuntu, install the required tools with:

```bash
sudo apt-get update
sudo apt-get install qpdf ghostscript optipng pngquant imagemagick
```

On Windows, install the corresponding command-line programs and ensure the PHP/Apache process can find them on `PATH`. Winget package IDs for the available tools include:

```powershell
winget install --id QPDF.QPDF --exact --source winget
winget install --id OptiPNG.OptiPNG --exact --source winget
winget install --id ImageMagick.ImageMagick.Q16 --exact --source winget
winget install --id ArtifexSoftware.GhostScript --exact --source winget
```

Install `pngquant` separately and make it available to the PHP worker, or set `FILESDRIVE_PNGQUANT_BINARY` to its executable path. If it is unavailable, PNGs still use lossless `optipng` optimization.

If a binary is installed outside `PATH`, set its executable path in the environment:

```dotenv
FILESDRIVE_QPDF_BINARY=qpdf
FILESDRIVE_OPTIPNG_BINARY=optipng
FILESDRIVE_PNGQUANT_BINARY=pngquant
FILESDRIVE_GHOSTSCRIPT_BINARY=gswin64c
FILESDRIVE_PDF_PRESET=/ebook
FILESDRIVE_PNG_QUALITY_MIN=70
FILESDRIVE_PNG_QUALITY_MAX=85
FILESDRIVE_IMAGEMAGICK_BINARY=magick
FILESDRIVE_OPTIMIZER_TIMEOUT=50
FILESDRIVE_IMAGE_QUALITY=65
FILESDRIVE_IMAGE_MAX_DIMENSION=2560
```

If PHP-FPM or Apache cannot find a tool on its `PATH`, set that variable to the full executable path. Clear Laravel's config cache and restart the PHP worker after changing environment variables.

FilesDrive accepts files up to 4 GiB. Chunk requests are normally 8 MB, so set PHP `upload_max_filesize` and `post_max_size` to at least `16M`. Reserve about four times the largest in-progress file size plus 64 MB of free space per simultaneous upload; a 4 GiB upload can therefore need about 16.1 GiB free. Optimization uses temporary files. Optimizing one file may take `FILESDRIVE_OPTIMIZER_TIMEOUT` seconds in total (50 by default); after that the original is stored. Keep it below the PHP-FPM/Apache and reverse-proxy timeouts, and raise both together if large PDFs should be compressed. `0` removes the limit.
