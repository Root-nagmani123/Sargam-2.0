# FilesDrive file optimization

PDFs and images skip the browser-side GZIP size scan. FilesDrive optimizes them on the server after upload: qpdf handles unsigned PDFs; ImageMagick re-encodes JPEG, WebP, and TIFF at `FILESDRIVE_IMAGE_QUALITY` (default 82, clamped to 40-95); pngquant can apply high-quality palette compression to PNGs using `FILESDRIVE_PNG_QUALITY_MIN` and `FILESDRIVE_PNG_QUALITY_MAX` (defaults 90-95), with optipng as a lossless fallback. The pngquant quality range permits subtle color differences; it skips output below the minimum. An optimized output replaces the uploaded bytes only when it validates and is smaller. Signed PDFs and unsupported image formats are preserved unchanged. Already optimized files may not shrink.

Install these local command-line tools on every application server and make them available on the PHP worker's `PATH`:

- `qpdf` for unsigned PDF validation and optimization
- `pngquant` and `optipng` for PNG
- ImageMagick 7 (`magick`) for JPEG, WebP, TIFF, GIF, and other raster formats

On Debian/Ubuntu, install the required tools with:

```bash
sudo apt-get update
sudo apt-get install qpdf optipng pngquant imagemagick
```

On Windows, install the corresponding command-line programs and ensure the PHP/Apache process can find them on `PATH`. Winget package IDs for the available tools include:

```powershell
winget install --id QPDF.QPDF --exact --source winget
winget install --id OptiPNG.OptiPNG --exact --source winget
winget install --id ImageMagick.ImageMagick.Q16 --exact --source winget
```

Install `pngquant` separately and make it available to the PHP worker, or set `FILESDRIVE_PNGQUANT_BINARY` to its executable path. If it is unavailable, PNGs still use lossless `optipng` optimization.

Install `gifsicle` separately if GIF optimization is needed.

If a binary is installed outside `PATH`, set its executable path in the environment:

```dotenv
FILESDRIVE_QPDF_BINARY=qpdf
FILESDRIVE_OPTIPNG_BINARY=optipng
FILESDRIVE_PNGQUANT_BINARY=pngquant
FILESDRIVE_PNG_QUALITY_MIN=90
FILESDRIVE_PNG_QUALITY_MAX=95
FILESDRIVE_IMAGEMAGICK_BINARY=magick
FILESDRIVE_OPTIMIZER_TIMEOUT=0
FILESDRIVE_IMAGE_QUALITY=82
```

If PHP-FPM or Apache cannot find a tool on its `PATH`, set that variable to the full executable path. Clear Laravel's config cache and restart the PHP worker after changing environment variables.

FilesDrive accepts files up to 4 GiB. Chunk requests are normally 8 MB, so set PHP `upload_max_filesize` and `post_max_size` to at least `16M`. Reserve about four times the largest in-progress file size plus 64 MB of free space per simultaneous upload; a 4 GiB upload can therefore need about 16.1 GiB free. Optimization uses temporary files. FilesDrive disables PHP's execution-time limit while finalizing an upload; configure PHP-FPM/Apache and any reverse-proxy timeouts to allow large PDF optimization to complete. `FILESDRIVE_OPTIMIZER_TIMEOUT=0` disables the optimizer process timeout.
FilesDrive accepts files up to 4 GiB. Chunk requests are normally 8 MB, so set PHP `upload_max_filesize` and `post_max_size` to at least `16M`. Reserve about four times the largest in-progress file size plus 64 MB of free space per simultaneous upload; a 4 GiB upload can therefore need about 16.1 GiB free. Optimization uses temporary files. Upload completion saves the original first and queues PDF/image optimization separately, so a slow qpdf/ImageMagick run cannot time out the browser upload request. Run a persistent worker on each deployment:

```bash
php artisan migrate
php artisan queue:work filesdrive --queue=filesdrive-optimization --timeout=0 --tries=1
```

The worker uses the dedicated `filesdrive_jobs` table and `filesdrive` database queue connection. If the worker is offline, uploads are still stored and optimization starts when it returns. Keep PHP-FPM/Apache and reverse-proxy timeouts suitable for the short chunk assembly request. `FILESDRIVE_OPTIMIZER_TIMEOUT=0` disables the optimizer process timeout.
