@extends('admin.layouts.master')

@section('title', 'Upload Files')
@section('page_title', 'Upload Files')
@section('page_subtitle', 'Upload files to ' . $driveCategory->drive_name)

@section('setup_content')
    <div class="container-fluid">
        <x-breadcrum title="Upload Files" :items="['Home', 'Files Drive', 'Drive Category Master', 'Upload Files']">
            <a href="{{ route('file-drive.drive-categories.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to categories
            </a>
        </x-breadcrum>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <div class="d-flex align-items-start gap-3 mb-4">
                    <div class="rounded-circle bg-primary-subtle text-primary p-3">
                        <i class="bi bi-cloud-arrow-up fs-4" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h5 class="mb-1">Upload to {{ $driveCategory->drive_name }}</h5>
                        <p class="text-muted mb-0">PDFs and images are compressed after upload when that makes them smaller. Large photos may be resized and images inside PDFs reduced in detail; the original is not kept. Digitally signed PDFs are never changed.</p>
                    </div>
                </div>

                <div class="border border-2 border-dashed rounded-3 p-4 text-center bg-light">
                    <i class="bi bi-files fs-2 text-primary" aria-hidden="true"></i>
                    <div class="mt-2 fw-semibold">Choose files to upload</div>
                    <div class="text-muted small mb-3">Any file type, up to {{ number_format($maxFileSize / 1073741824, 0) }} GB per file</div>
                    <label class="btn btn-primary mb-0" for="drive-file-input">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Select files
                    </label>
                    <input id="drive-file-input" type="file" multiple class="visually-hidden">
                </div>
            </div>
        </div>

        <div id="drive-upload-alert" class="alert d-none" role="alert"></div>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <div>
                    <h5 class="mb-0">Upload queue</h5>
                    <small class="text-muted" id="drive-upload-count">No files selected</small>
                </div>
                <button type="button" class="btn btn-success" id="drive-upload-start" disabled>
                    <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Upload files
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">File</th>
                                <th style="min-width: 240px;">Save as</th>
                                <th style="min-width: 220px;">Progress</th>
                                <th style="width: 130px;">Status</th>
                                <th class="text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody id="drive-upload-list">
                            <tr id="drive-upload-empty">
                                <td colspan="5" class="text-center text-muted py-5">Your selected files will appear here.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <input type="hidden" id="drive-upload-token" value="{{ csrf_token() }}">
    <input type="hidden" id="drive-upload-start-url" value="{{ route('file-drive.drive-categories.files.uploads.start', $driveCategory) }}">
    <input type="hidden" id="drive-upload-max-size" value="{{ $maxFileSize }}">
@endsection

@push('scripts')
    <script>
        (function () {
            var fileInput = document.getElementById('drive-file-input');
            var list = document.getElementById('drive-upload-list');
            var emptyRow = document.getElementById('drive-upload-empty');
            var countLabel = document.getElementById('drive-upload-count');
            var startButton = document.getElementById('drive-upload-start');
            var alertBox = document.getElementById('drive-upload-alert');
            var csrfToken = document.getElementById('drive-upload-token').value;
            var maxFileSize = Number(document.getElementById('drive-upload-max-size').value);
            var queue = [];
            var isUploading = false;

            function showAlert(message, type) {
                alertBox.textContent = message;
                alertBox.className = 'alert alert-' + type;
            }

            function errorMessage(response, result) {
                if (result && result.errors) {
                    var fields = Object.keys(result.errors);
                    if (fields.length && result.errors[fields[0]].length) {
                        return result.errors[fields[0]][0];
                    }
                }
                return (result && result.message) || ('Upload request failed (' + response.status + ').');
            }

            function basenameWithoutExtension(name) {
                var dot = name.lastIndexOf('.');
                return dot > 0 ? name.slice(0, dot) : name;
            }

            function updateQueueCount() {
                var activeCount = queue.filter(function (item) {
                    return item.state !== 'removed';
                }).length;
                countLabel.textContent = activeCount
                    ? activeCount + (activeCount === 1 ? ' file selected' : ' files selected')
                    : 'No files selected';
                emptyRow.classList.toggle('d-none', activeCount > 0);
                startButton.disabled = isUploading || !queue.some(function (item) {
                    return item.state === 'queued';
                });
            }

            function addFile(file) {
                var id = 'drive-upload-' + Date.now() + '-' + Math.random().toString(16).slice(2);
                var row = document.createElement('tr');
                var nameCell = document.createElement('td');
                var nameWrap = document.createElement('div');
                var fileName = document.createElement('div');
                var fileSize = document.createElement('small');
                var customNameCell = document.createElement('td');
                var nameInput = document.createElement('input');
                var progressCell = document.createElement('td');
                var progress = document.createElement('div');
                var progressBar = document.createElement('div');
                var progressLabel = document.createElement('small');
                var statusCell = document.createElement('td');
                var actionCell = document.createElement('td');
                var actionButton = document.createElement('button');
                var item = {
                    id: id,
                    file: file,
                    row: row,
                    nameInput: nameInput,
                    progressBar: progressBar,
                    progressLabel: progressLabel,
                    statusCell: statusCell,
                    actionButton: actionButton,
                    state: 'queued',
                    cancelRequested: false,
                    xhr: null,
                    session: null,
                    retryAllowed: false
                };

                row.id = id;
                nameCell.className = 'ps-4';
                nameWrap.className = 'd-flex align-items-center gap-2';
                fileName.className = 'fw-semibold text-break';
                fileName.textContent = file.name;
                fileSize.className = 'text-muted d-block';
                fileSize.textContent = formatBytes(file.size);
                nameWrap.appendChild(fileName);
                nameWrap.appendChild(fileSize);
                nameCell.appendChild(nameWrap);

                nameInput.type = 'text';
                nameInput.className = 'form-control form-control-sm';
                nameInput.maxLength = 200;
                nameInput.value = basenameWithoutExtension(file.name);
                nameInput.setAttribute('aria-label', 'Save name for ' + file.name);
                customNameCell.appendChild(nameInput);
                var nameHelp = document.createElement('small');
                nameHelp.className = 'text-muted d-block mt-1';
                nameHelp.textContent = 'File extension is preserved.';
                customNameCell.appendChild(nameHelp);

                progress.className = 'progress';
                progress.style.height = '8px';
                progressBar.className = 'progress-bar';
                progressBar.style.width = '0%';
                progress.appendChild(progressBar);
                progressLabel.className = 'text-muted small d-block mt-1';
                progressLabel.textContent = '0%';
                progressCell.appendChild(progress);
                progressCell.appendChild(progressLabel);

                statusCell.innerHTML = '<span class="badge text-bg-secondary">Queued</span>';
                actionButton.type = 'button';
                actionButton.className = 'btn btn-sm btn-outline-danger';
                actionButton.textContent = 'Remove';
                actionCell.className = 'text-end pe-4';
                actionCell.appendChild(actionButton);

                row.appendChild(nameCell);
                row.appendChild(customNameCell);
                row.appendChild(progressCell);
                row.appendChild(statusCell);
                row.appendChild(actionCell);
                list.appendChild(row);
                queue.push(item);

                actionButton.addEventListener('click', function () {
                    if (item.state === 'uploading') {
                        item.cancelRequested = true;
                        if (item.xhr) {
                            item.xhr.abort();
                        }
                        actionButton.disabled = true;
                        actionButton.textContent = 'Cancelling...';
                    } else if (item.state === 'error' && item.retryAllowed && !isUploading) {
                        item.state = 'queued';
                        item.cancelRequested = false;
                        item.retryAllowed = false;
                        setProgress(item, 0);
                        setStatus(item, 'Queued', 'secondary');
                        item.progressLabel.textContent = 'Ready to retry.';
                        actionButton.textContent = 'Remove';
                        actionButton.disabled = false;
                        updateQueueCount();
                    } else if ((item.state === 'queued' || item.state === 'invalid') && !isUploading) {
                        item.state = 'removed';
                        row.remove();
                        updateQueueCount();
                    }
                });

                if (file.size < 1 || file.size > maxFileSize) {
                    item.state = 'invalid';
                    setStatus(item, file.size < 1 ? 'Empty file' : 'Too large', 'danger');
                    progressLabel.textContent = file.size < 1
                        ? 'Empty files are not supported.'
                        : 'File exceeds the ' + formatBytes(maxFileSize) + ' limit.';
                    nameInput.disabled = true;
                    actionButton.textContent = 'Remove';
                    actionButton.className = 'btn btn-sm btn-outline-secondary';
                }

                updateQueueCount();
            }

            function formatBytes(bytes) {
                if (bytes < 1024) return bytes + ' B';
                var units = ['KB', 'MB', 'GB'];
                var value = bytes;
                var unit = -1;
                do {
                    value /= 1024;
                    unit++;
                } while (value >= 1024 && unit < units.length - 1);
                return value.toFixed(value >= 10 ? 0 : 1) + ' ' + units[unit];
            }

            function setStatus(item, text, color) {
                item.statusCell.innerHTML = '';
                var badge = document.createElement('span');
                badge.className = 'badge text-bg-' + color;
                badge.textContent = text;
                item.statusCell.appendChild(badge);
            }

            function setProgress(item, percent) {
                var bounded = Math.max(0, Math.min(100, percent));
                item.progressBar.style.width = bounded + '%';
                item.progressLabel.textContent = Math.floor(bounded) + '%';
            }

            function gzipStream(file, onProgress) {
                var processedBytes = 0;
                var progressTransform = new TransformStream({
                    transform: function (chunk, controller) {
                        processedBytes += chunk.byteLength;
                        if (onProgress) onProgress(processedBytes);
                        controller.enqueue(chunk);
                    }
                });

                return file.stream()
                    .pipeThrough(progressTransform)
                    .pipeThrough(new CompressionStream('gzip'));
            }

            function isPdfOrImage(file) {
                var mimeType = (file.type || '').toLowerCase();
                var extension = (file.name.split('.').pop() || '').toLowerCase();

                return mimeType === 'application/pdf'
                    || mimeType.indexOf('image/') === 0
                    || extension === 'pdf'
                    || ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'tif', 'tiff', 'heic', 'heif'].indexOf(extension) !== -1;
            }

            async function measureGzipSize(item) {
                var compressedSize = 0;
                var reader = gzipStream(item.file, function (processedBytes) {
                    if (item.cancelRequested) throw new Error('Upload cancelled.');
                    setProgress(item, (processedBytes / item.file.size) * 100);
                    item.progressLabel.textContent = 'Preparing lossless compression... ' + Math.floor((processedBytes / item.file.size) * 100) + '%';
                }).getReader();

                while (true) {
                    if (item.cancelRequested) {
                        await reader.cancel();
                        throw new Error('Upload cancelled.');
                    }
                    var result = await reader.read();
                    if (result.done) break;
                    compressedSize += result.value.byteLength;
                }

                return compressedSize;
            }

            async function readJson(response) {
                var result = await response.json().catch(function () { return {}; });
                if (!response.ok) {
                    throw new Error(errorMessage(response, result));
                }
                return result;
            }

            function sendChunk(url, index, blob, item, completedBytes, fileSize) {
                return new Promise(function (resolve, reject) {
                    var xhr = new XMLHttpRequest();
                    var formData = new FormData();
                    formData.append('chunk_index', index);
                    formData.append('chunk', blob, 'chunk.part');
                    item.xhr = xhr;
                    xhr.open('POST', url);
                    xhr.setRequestHeader('Accept', 'application/json');
                    xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
                    xhr.upload.onprogress = function (event) {
                        if (event.lengthComputable) {
                            var currentChunkBytes = Math.min(blob.size, event.loaded);
                            setProgress(item, ((completedBytes + currentChunkBytes) / fileSize) * 100);
                        }
                    };
                    xhr.onload = function () {
                        item.xhr = null;
                        var response = { status: xhr.status };
                        var result;
                        try {
                            result = JSON.parse(xhr.responseText || '{}');
                        } catch (error) {
                            result = {};
                        }
                        if (xhr.status >= 200 && xhr.status < 300) {
                            resolve(result);
                        } else {
                            reject(new Error(errorMessage(response, result)));
                        }
                    };
                    xhr.onerror = function () {
                        item.xhr = null;
                        reject(new Error('Network error while uploading a file chunk.'));
                    };
                    xhr.onabort = function () {
                        item.xhr = null;
                        reject(new Error('Upload cancelled.'));
                    };
                    xhr.send(formData);
                });
            }

            async function cancelSession(item) {
                if (!item.session) return;
                var response = await fetch(item.session.cancel_url, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    }
                });
                if (!response.ok) {
                    throw new Error('The server could not confirm upload cleanup.');
                }
                item.session = null;
            }

            async function uploadFile(item) {
                item.state = 'uploading';
                item.nameInput.disabled = true;
                item.actionButton.textContent = 'Cancel';
                item.actionButton.disabled = false;
                item.actionButton.className = 'btn btn-sm btn-outline-danger';
                setStatus(item, 'Preparing', 'info');

                var prepared = {
                    size: item.file.size,
                    isCompressed: false,
                    note: ''
                };
                if (isPdfOrImage(item.file)) {
                    prepared.note = 'Skipping browser gzip for this file type; FilesDrive will optimize it after upload when possible.';
                    prepared.noticeType = 'info';
                } else if (typeof CompressionStream === 'function'
                    && typeof TransformStream === 'function'
                    && typeof item.file.stream === 'function') {
                    var compressedSize = await measureGzipSize(item);
                    if (compressedSize < item.file.size) {
                        prepared.size = compressedSize;
                        prepared.isCompressed = true;
                    } else {
                        prepared.note = 'No lossless size reduction; uploading the original.';
                    }
                } else {
                    prepared.note = 'Streaming compression is not supported by this browser; uploading the original.';
                }

                if (item.cancelRequested) throw new Error('Upload cancelled.');
                item.prepared = prepared;
                setProgress(item, 0);
                item.progressLabel.textContent = prepared.note || 'Compression ready; starting upload.';
                if (prepared.note) showAlert(item.file.name + ': ' + prepared.note, prepared.noticeType || 'warning');

                var response = await fetch(document.getElementById('drive-upload-start-url').value, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({
                        original_name: item.file.name,
                        desired_name: item.nameInput.value.trim(),
                        file_size: prepared.size,
                        original_size: item.file.size,
                        is_compressed: prepared.isCompressed,
                        mime_type: item.file.type || null
                    })
                });
                item.session = await readJson(response);
                setStatus(item, 'Uploading', 'primary');
                setProgress(item, 0);

                var completedBytes = 0;
                if (prepared.isCompressed) {
                    var reader = gzipStream(item.file).getReader();
                    var buffer = new Uint8Array(item.session.chunk_size);
                    var bufferedBytes = 0;
                    var chunkIndex = 0;

                    while (true) {
                        if (item.cancelRequested) {
                            await reader.cancel();
                            throw new Error('Upload cancelled.');
                        }
                        var compressedChunk = await reader.read();
                        if (compressedChunk.done) break;

                        var offset = 0;
                        while (offset < compressedChunk.value.byteLength) {
                            var copyLength = Math.min(
                                buffer.byteLength - bufferedBytes,
                                compressedChunk.value.byteLength - offset
                            );
                            buffer.set(compressedChunk.value.subarray(offset, offset + copyLength), bufferedBytes);
                            bufferedBytes += copyLength;
                            offset += copyLength;

                            if (bufferedBytes === buffer.byteLength) {
                                var fullChunk = new Blob([buffer]);
                                await sendChunk(item.session.chunk_url, chunkIndex, fullChunk, item, completedBytes, prepared.size);
                                completedBytes += bufferedBytes;
                                chunkIndex++;
                                setProgress(item, (completedBytes / prepared.size) * 100);
                                buffer = new Uint8Array(item.session.chunk_size);
                                bufferedBytes = 0;
                            }
                        }
                    }

                    if (bufferedBytes > 0) {
                        var finalChunk = new Blob([buffer.subarray(0, bufferedBytes)]);
                        await sendChunk(item.session.chunk_url, chunkIndex, finalChunk, item, completedBytes, prepared.size);
                        completedBytes += bufferedBytes;
                        chunkIndex++;
                        setProgress(item, (completedBytes / prepared.size) * 100);
                    }

                    if (completedBytes !== prepared.size || chunkIndex !== item.session.total_chunks) {
                        throw new Error('The compressed file changed between preparation and upload. Please retry.');
                    }
                } else {
                    for (var index = 0; index < item.session.total_chunks; index++) {
                        if (item.cancelRequested) throw new Error('Upload cancelled.');
                        var start = index * item.session.chunk_size;
                        var end = Math.min(start + item.session.chunk_size, item.file.size);
                        var chunk = item.file.slice(start, end);
                        await sendChunk(item.session.chunk_url, index, chunk, item, completedBytes, item.file.size);
                        completedBytes += chunk.size;
                        setProgress(item, (completedBytes / item.file.size) * 100);
                    }
                }

                if (item.cancelRequested) throw new Error('Upload cancelled.');
                setStatus(item, 'Verifying', 'info');
                item.progressLabel.textContent = 'Verifying and saving the file...';
                var completeResponse = await fetch(item.session.complete_url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    }
                });
                var result = await readJson(completeResponse);
                item.session = null;
                item.state = 'complete';
                setProgress(item, 100);
                setStatus(item, 'Complete', 'success');
                var optimizationMessage = result.optimized
                    ? ' - ' + formatBytes(item.file.size) + ' to ' + formatBytes(result.file_size) + ' (optimized)'
                    : result.optimization_message
                        ? ' - ' + result.optimization_message
                        : result.compressed
                            ? ' - compressed losslessly'
                            : ' - original preserved';
                item.progressLabel.textContent = (result.file_name || 'Uploaded successfully') + optimizationMessage;
                item.actionButton.disabled = true;
                item.actionButton.textContent = 'Done';
            }

            startButton.addEventListener('click', async function () {
                if (isUploading) return;
                isUploading = true;
                showAlert('Uploads are processed one at a time to keep server load bounded. You can cancel an individual file while it is uploading.', 'info');
                updateQueueCount();

                for (var index = 0; index < queue.length; index++) {
                    var item = queue[index];
                    if (item.state !== 'queued') continue;
                    if (!item.nameInput.value.trim()) {
                        setStatus(item, 'Name required', 'danger');
                        item.progressLabel.textContent = 'Enter a file name to continue.';
                        continue;
                    }

                    try {
                        await uploadFile(item);
                    } catch (error) {
                        if (item.cancelRequested) {
                            var cleanupWarning = '';
                            try {
                                await cancelSession(item);
                            } catch (cancelError) {
                                cleanupWarning = ' Server cleanup could not be confirmed; temporary upload data expires automatically within 24 hours.';
                            }
                            item.state = 'cancelled';
                            setStatus(item, 'Cancelled', 'secondary');
                            item.progressLabel.textContent = 'Upload cancelled.';
                            item.actionButton.disabled = true;
                            item.actionButton.textContent = 'Cancelled';
                            if (cleanupWarning) {
                                showAlert(cleanupWarning.trim(), 'warning');
                            }
                        } else {
                            var failureMessage = error.message;
                            var retryAllowed = true;
                            if (item.session) {
                                try {
                                    await cancelSession(item);
                                } catch (cleanupError) {
                                    failureMessage += ' Temporary upload data could not be removed immediately and will expire within 24 hours.';
                                    retryAllowed = false;
                                }
                            }
                            item.state = 'error';
                            item.retryAllowed = retryAllowed;
                            item.nameInput.disabled = !retryAllowed;
                            setStatus(item, 'Failed', 'danger');
                            item.progressLabel.textContent = failureMessage;
                            item.actionButton.disabled = !retryAllowed;
                            item.actionButton.textContent = retryAllowed ? 'Retry' : 'Failed';
                            showAlert(item.file.name + ': ' + failureMessage, 'danger');
                        }
                    }
                }

                isUploading = false;
                updateQueueCount();
                if (queue.every(function (item) { return item.state === 'complete' || item.state === 'removed' || item.state === 'cancelled'; })) {
                    showAlert('All queued files have been processed.', 'success');
                }
            });

            fileInput.addEventListener('change', function () {
                Array.prototype.forEach.call(fileInput.files, addFile);
                fileInput.value = '';
            });

            updateQueueCount();
        })();
    </script>
@endpush
