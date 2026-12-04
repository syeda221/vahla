@extends('admin_panel.layout.app')

@section('content')
    <div class="main-content">
        <div class="main-content-inner">
            <div class="container">
                <div class="row">
                    <div class="col-lg-12">

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h3 class="fw-bold mb-0 text-dark"><i class="fas fa-undo-alt text-danger me-2"></i> Sale Returns</h3>
                                <small class="text-muted">Manage all customer sale returns & direct returns</small>
                            </div>
                            <div class="d-flex gap-2">
                                <a class="btn btn-danger shadow-sm fw-bold d-inline-flex align-items-center gap-2" href="{{ route('sale.return.create_direct') }}">
                                    <i class="fas fa-plus-circle"></i> Create Sale Return
                                </a>
                                <a class="btn btn-outline-secondary d-inline-flex align-items-center gap-1" href="{{ route('sale.index') }}">
                                    <i class="fas fa-arrow-left"></i> Back to Sales
                                </a>
                            </div>
                        </div>

                        <div class="border mt-1 shadow rounded bg-white">
                            <div class="table-responsive mt-4 mb-5 p-3">
                                <table id="return-table" class="table table-bordered text-center">
                                    <thead class="bg-info text-white">
                                        <tr>
                                            <th>ID</th>
                                            <th>Invoice #</th>
                                            <th>customer</th>
                                            <th>Warehouse</th>
                                            <th>Return Date</th>
                                            <th>Return Amount</th>
                                            <th>Original Purchase</th>
                                            <th>Total Returned</th>
                                            <th>New Net Amount</th>
                                            <th>New Due</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($returns as $return)
                                            @php
                                                $isFullReturn =
                                                    $return->sale &&
                                                    ($return->sale->sale_status === 'returned' ||
                                                     $return->sale->return_status === 'full' ||
                                                     ($return->original_net_amount > 0 && $return->total_returned >= ($return->original_net_amount - 0.01)));
                                                $isPartialReturn =
                                                    $return->sale && !$isFullReturn && $return->total_returned > 0;
                                            @endphp
                                            <tr>
                                                <td>{{ $return->id }}</td>
                                                <td>
                                                    <strong>{{ $return->return_invoice }}</strong>
                                                    @if ($return->sale)
                                                        <br><small class="text-muted">Orig:
                                                            {{ $return->sale->invoice_no }}</small>
                                                    @else
                                                        <br><span class="badge bg-secondary" style="font-size: 0.65rem;">Direct Return</span>
                                                    @endif
                                                </td>
                                                <td>{{ $return->customer->customer_name ?? 'N/A' }}</td>
                                                <td>{{ $return->warehouse->warehouse_name ?? 'N/A' }}</td>
                                                <td>{{ \Carbon\Carbon::parse($return->return_date)->format('d/m/Y') }}</td>

                                                {{-- Return Amount --}}
                                                <td class="text-danger">
                                                    <strong>-{{ number_format($return->net_amount, 2) }}</strong>
                                                </td>

                                                {{-- Original Purchase Amount --}}
                                                <td>
                                                    @if ($return->sale)
                                                        {{ number_format($return->original_net_amount, 2) }}
                                                    @else
                                                        <span class="text-muted">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- Total Returned --}}
                                                <td class="text-danger">
                                                    @if ($return->sale)
                                                        <strong>{{ number_format($return->total_returned, 2) }}</strong>
                                                    @else
                                                        <span class="text-muted">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- New Net Amount --}}
                                                <td class="text-success">
                                                    @if ($return->sale)
                                                        <strong>{{ number_format($return->new_net_amount, 2) }}</strong>
                                                    @else
                                                        <span class="text-muted">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- New Due Amount --}}
                                                <td class="text-warning">
                                                    @if ($return->sale)
                                                        @if (($return->return_credit ?? 0) > 0.001)
                                                            <strong class="text-info">Credit: {{ number_format($return->return_credit, 2) }}</strong>
                                                        @else
                                                            <strong>{{ number_format($return->new_due_amount, 2) }}</strong>
                                                        @endif
                                                    @else
                                                        <span class="text-muted">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- Status Badge --}}
                                                <td>
                                                    @if ($isFullReturn)
                                                        <span class="badge bg-danger">Full Return</span>
                                                    @elseif($isPartialReturn)
                                                        <span class="badge bg-warning">Partial Return</span>
                                                    @else
                                                        <span class="badge bg-secondary">Standalone</span>
                                                    @endif
                                                </td>

                                                <td>
                                                    <a href="{{ route('sale.return.view', $return->id) }}"
                                                        class="btn btn-sm btn-primary">View</a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Scripts --}}
                        <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
                        <script src="{{ asset('assets/js/jquery.min.js') }}"></script>
                        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
                        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

                        <script>
                            $(document).ready(function() {
                                $('#return-table').DataTable({
                                    "pageLength": 50,
                                    "lengthMenu": [
                                        [25, 50, 100, 250],
                                        ['25 rows', '50 rows', '100 rows', '250 rows']
                                    ],
                                    "order": [
                                        [0, 'desc']
                                    ],
                                    "language": {
                                        "search": "Search Return:",
                                        "lengthMenu": "_MENU_"
                                    }
                                });
                            });
                        </script>

                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

