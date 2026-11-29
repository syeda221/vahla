<div class="modal fade" id="modalAddInvoiceSeries" tabindex="-1" aria-labelledby="modalAddInvoiceSeriesLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom bg-light px-3 py-2">
                <h6 class="modal-title fw-bold text-dark mb-0" id="modalAddInvoiceSeriesLabel">
                    <i class="fas fa-barcode text-success me-1"></i> Add Invoice Series
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formAddInvoiceSeries">
                @csrf
                <div class="modal-body p-3">
                    <div class="mb-2">
                        <label class="form-label small fw-bold text-secondary mb-1">Prefix (e.g., SQ, POS, TAX, CO)</label>
                        <input type="text" name="prefix" id="seriesPrefixInput" class="form-control form-control-sm text-uppercase fw-bold" placeholder="e.g. SQ" required style="letter-spacing: 1px;">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold text-secondary mb-1">Starting Number (Counter)</label>
                        <input type="number" name="next_number" id="seriesNextNumInput" class="form-control form-control-sm fw-bold text-primary" placeholder="e.g. 1" min="1" value="1" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold text-secondary mb-1">Padding Length (Zero Digits)</label>
                        <select name="padding" id="seriesPaddingSelect" class="form-select form-select-sm fw-bold">
                            <option value="3">3 Digits (e.g., 001)</option>
                            <option value="4" selected>4 Digits (e.g., 0001)</option>
                            <option value="6">6 Digits (e.g., 000001)</option>
                            <option value="8">8 Digits (e.g., 00000001)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light border-top p-2 px-3">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm fw-bold px-3" id="btnSaveSeries">
                        <i class="fas fa-save me-1"></i> Save &amp; Select
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {
        let currentInvoicePrefix = @json($initialPrefix ?? 'INV');

        function syncSeriesActiveUi(prefix) {
            currentInvoicePrefix = prefix;
            $('#activePrefixLabel').text(prefix);
            $('#activeInvoicePrefixInput').val(prefix);

            $('#dropdownInvoiceSeriesList a[data-prefix]')
                .removeClass('text-primary active bg-light')
                .addClass('text-dark');
            $('#dropdownInvoiceSeriesList a[data-prefix]')
                .find('.fa-check-circle')
                .removeClass('fas fa-check-circle text-primary')
                .addClass('far fa-circle text-muted')
                .css('font-size', '11px');

            let activeItem = $(`#dropdownInvoiceSeriesList a[data-prefix="${prefix}"]`);
            activeItem.removeClass('text-dark').addClass('text-primary active bg-light');
            activeItem.find('.fa-circle')
                .removeClass('far fa-circle text-muted')
                .addClass('fas fa-check-circle text-primary')
                .css('font-size', '');
        }

        function fetchNextInvoiceNo(prefix) {
            $('#iconRefreshInvoice').addClass('fa-spin text-primary');
            $.ajax({
                url: "{{ route('invoice_series.generate_no') }}",
                type: "GET",
                data: { prefix: prefix },
                success: function(res) {
                    if (res.invoice_no) {
                        $('#inputInvoiceNo').val(res.invoice_no);
                    }
                },
                complete: function() {
                    setTimeout(() => {
                        $('#iconRefreshInvoice').removeClass('fa-spin text-primary');
                    }, 300);
                }
            });
        }

        $(document).off('click.invSeries', '#btnInvoicePrefix').on('click.invSeries', '#btnInvoicePrefix', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $('#dropdownInvoiceSeriesList').toggleClass('show');
        });

        $(document).off('click.invSeriesClose').on('click.invSeriesClose', function(e) {
            if (!$(e.target).closest('.invoice-group').length) {
                $('#dropdownInvoiceSeriesList').removeClass('show');
            }
        });

        $(document).off('click.invSeriesItem', '#dropdownInvoiceSeriesList a[data-prefix]').on('click.invSeriesItem', '#dropdownInvoiceSeriesList a[data-prefix]', function(e) {
            e.preventDefault();
            let prefix = $(this).data('prefix');
            if (!prefix) return;

            syncSeriesActiveUi(prefix);
            $('#dropdownInvoiceSeriesList').removeClass('show');
            fetchNextInvoiceNo(prefix);
        });

        $(document).off('click.invSeriesRefresh', '#btnRefreshInvoiceNo').on('click.invSeriesRefresh', '#btnRefreshInvoiceNo', function() {
            fetchNextInvoiceNo(currentInvoicePrefix);
        });

        $(document).off('click.invSeriesAdd', '#btnOpenAddSeriesModal').on('click.invSeriesAdd', '#btnOpenAddSeriesModal', function(e) {
            e.preventDefault();
            $('#dropdownInvoiceSeriesList').removeClass('show');
            $('#modalAddInvoiceSeries').modal('show');
        });

        $('#formAddInvoiceSeries').off('submit.invSeries').on('submit.invSeries', function(e) {
            e.preventDefault();
            let formData = $(this).serialize();
            let btn = $('#btnSaveSeries');

            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Saving…');

            $.ajax({
                url: "{{ route('invoice_series.store') }}",
                type: "POST",
                data: formData,
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(res) {
                    btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save &amp; Select');

                    if (res.success) {
                        $('#modalAddInvoiceSeries').modal('hide');
                        $('body').removeClass('modal-open');
                        $('.modal-backdrop').remove();
                        $('#formAddInvoiceSeries')[0].reset();

                        $('#inputInvoiceNo').val(res.invoice_no);

                        let existingItem = $(`#dropdownInvoiceSeriesList a[data-prefix="${res.prefix}"]`);
                        if (existingItem.length > 0) {
                            existingItem.data('next', res.series.next_number).data('padding', res.series.padding);
                        } else {
                            let newItemHtml = `<li>
                                <a class="dropdown-item fw-bold py-2 px-3 d-flex align-items-center justify-content-between text-primary active bg-light"
                                   href="javascript:void(0)"
                                   data-prefix="${res.prefix}"
                                   data-next="${res.series.next_number}"
                                   data-padding="${res.series.padding}">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="fas fa-check-circle text-primary"></i>
                                        <div>
                                            <span class="badge bg-primary text-white font-monospace px-2 py-1 me-1">${res.prefix}</span>
                                            <span class="small fw-semibold">${res.prefix} Series</span>
                                        </div>
                                    </div>
                                    <span class="text-muted small font-monospace">(${res.series.padding}d)</span>
                                </a>
                            </li>`;
                            $('#dropdownInvoiceSeriesList li:has(hr)').before(newItemHtml);
                        }

                        syncSeriesActiveUi(res.prefix);

                        if (typeof showAlert === 'function') {
                            showAlert('success', res.message);
                        } else if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'success', title: 'Saved!', text: res.message, timer: 1500, showConfirmButton: false });
                        }
                    }
                },
                error: function(err) {
                    btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save &amp; Select');
                    let msg = 'Error saving series. Please check form inputs.';
                    if (err.responseJSON && err.responseJSON.errors) {
                        msg = Object.values(err.responseJSON.errors).flat().join('\n');
                    } else if (err.responseJSON && err.responseJSON.message) {
                        msg = err.responseJSON.message;
                    }

                    if (typeof showAlert === 'function') {
                        showAlert('error', msg);
                    } else if (typeof Swal !== 'undefined') {
                        Swal.fire('Error', msg, 'error');
                    } else {
                        alert(msg);
                    }
                }
            });
        });
    });
</script>
