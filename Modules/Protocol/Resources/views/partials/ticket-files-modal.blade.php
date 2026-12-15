<div class="modal fade" id="ticketFilesModal" tabindex="-1" aria-labelledby="ticketFilesModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content protocol-modal">
      <div class="modal-header">
        <h5 class="modal-title" id="ticketFilesModalLabel">Uploaded Tickets</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="ticketFilesList" class="list-group" aria-live="polite"></div>
      </div>
    </div>
  </div>
</div>

@push('scripts')
  <script>
    $(function () {
      var ticketFilesModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('ticketFilesModal'));
      var ticketFilesTitle = document.getElementById('ticketFilesModalLabel');
      var ticketFilesList = document.getElementById('ticketFilesList');

      $(document).on('click', '.js-ticket-files', function () {
        var url = this.getAttribute('data-ticket-files-url');
        var requestNumber = this.getAttribute('data-request-number');
        ticketFilesTitle.textContent = 'Uploaded Tickets for ' + requestNumber;
        ticketFilesList.textContent = 'Loading uploaded tickets…';
        ticketFilesModal.show();

        fetch(url, { headers: { 'Accept': 'application/json' } })
          .then(function (response) {
            if (!response.ok) throw new Error('Unable to load tickets.');
            return response.json();
          })
          .then(function (data) {
            if (!Array.isArray(data.files)) throw new Error('Invalid ticket list response.');
            ticketFilesList.innerHTML = '';
            if (data.files.length === 0) {
              ticketFilesList.textContent = 'No ticket files have been uploaded.';
              return;
            }

            data.files.forEach(function (file) {
              var item = document.createElement('div');
              item.className = 'list-group-item d-flex justify-content-between align-items-center gap-3';
              var details = document.createElement('div');
              var name = document.createElement('div');
              name.className = 'fw-semibold text-break';
              name.textContent = file.name;
              details.appendChild(name);
              if (file.uploaded_at) {
                var uploadedAt = document.createElement('small');
                uploadedAt.className = 'text-muted';
                uploadedAt.textContent = file.uploaded_at;
                details.appendChild(uploadedAt);
              }

              var download = document.createElement('a');
              download.className = 'btn btn-sm btn-outline-primary flex-shrink-0';
              download.href = file.url;
              download.textContent = 'Download';
              item.appendChild(details);
              item.appendChild(download);
              ticketFilesList.appendChild(item);
            });
          })
          .catch(function () {
            ticketFilesList.textContent = 'Unable to load uploaded tickets. Please try again.';
          });
      });
    });
  </script>
@endpush
