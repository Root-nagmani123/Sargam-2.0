<div class="modal fade" id="library-acquisition-details-modal" tabindex="-1"
    aria-labelledby="library-acquisition-details-title" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="library-acquisition-details-title">Book request details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="library-acquisition-details-loading" role="status">Loading request details...</div>
        <div id="library-acquisition-details-error" class="alert alert-danger d-none" role="alert"></div>
        <dl id="library-acquisition-details-content" class="row mb-0 d-none">
          <dt class="col-sm-3">Book name</dt>
          <dd class="col-sm-9" id="acquisition-detail-book-name"></dd>
          <dt class="col-sm-3">Author</dt>
          <dd class="col-sm-9" id="acquisition-detail-author"></dd>
          <dt class="col-sm-3">Publish year</dt>
          <dd class="col-sm-9" id="acquisition-detail-publish-year"></dd>
          <dt class="col-sm-3 acquisition-requester-detail d-none">Requester</dt>
          <dd class="col-sm-9 acquisition-requester-detail d-none" id="acquisition-detail-requester"></dd>
          <dt class="col-sm-3 acquisition-requester-detail d-none">Department</dt>
          <dd class="col-sm-9 acquisition-requester-detail d-none" id="acquisition-detail-department"></dd>
          <dt class="col-sm-3">Status</dt>
          <dd class="col-sm-9" id="acquisition-detail-status"></dd>
          <dt class="col-sm-3">Request remark</dt>
          <dd class="col-sm-9 text-break" id="acquisition-detail-remark"></dd>
          <dt class="col-sm-3">Librarian remark</dt>
          <dd class="col-sm-9 text-break" id="acquisition-detail-status-remark"></dd>
        </dl>
      </div>
    </div>
  </div>
</div>

@push('scripts')
  <script>
    $(function () {
      var modal = bootstrap.Modal.getOrCreateInstance(
        document.getElementById('library-acquisition-details-modal')
      );

      $(document).on('click', '.js-view-acquisition', function () {
        var $loading = $('#library-acquisition-details-loading');
        var $content = $('#library-acquisition-details-content');
        var $error = $('#library-acquisition-details-error');

        $('.acquisition-requester-detail').addClass('d-none');
        $loading.removeClass('d-none');
        $content.addClass('d-none');
        $error.addClass('d-none').text('');
        modal.show();

        $.ajax({
          url: this.dataset.detailsUrl,
          method: 'GET',
          dataType: 'json',
          cache: false
        }).done(function (details) {
          $('#acquisition-detail-book-name').text(details.book_name || '-');
          $('#acquisition-detail-author').text(details.author || '-');
          $('#acquisition-detail-publish-year').text(details.publish_year || '-');
          if (Object.prototype.hasOwnProperty.call(details, 'requester_name')) {
            $('#acquisition-detail-requester').text(details.requester_name || '-');
            $('#acquisition-detail-department').text(details.requester_department || '-');
            $('.acquisition-requester-detail').removeClass('d-none');
          }
          $('#acquisition-detail-status').text(details.status || '-');
          $('#acquisition-detail-remark').text(details.remark || '-');
          $('#acquisition-detail-status-remark').text(details.status_remark || '-');
          $loading.addClass('d-none');
          $content.removeClass('d-none');
        }).fail(function () {
          $loading.addClass('d-none');
          $error.text('Unable to load request details. Please try again.').removeClass('d-none');
        });
      });
    });
  </script>
@endpush
