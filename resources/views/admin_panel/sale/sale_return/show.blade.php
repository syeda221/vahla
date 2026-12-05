@extends('admin_panel.layout.app')

@section('content')
    <div class="main-content">
        <div class="main-content-inner">
            <div class="container-fluid py-4">

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h4 class="fw-bold mb-0 text-dark">Sale Return Details</h4>
                        <p class="text-muted mb-0 small">Return Invoice: {{ $return->return_invoice }}</p>
                    </div>
                    <div>
                        <a href="{{ route('sale.return.index') }}" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Back to List
                        </a>
                    </div>
                </div>

                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-body p-4">

                        {{-- Return Header Info --}}
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h6 class="text-muted text-uppercase small mb-3">Return Information</h6>
                                <table class="table table-sm">
                                    <tr>
                                        <td class="fw-bold">Return Invoice:</td>
                                        <td>{{ $return->return_invoice }}</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Original Invoice:</td>
                                        <td>
                                            @if ($return->sale)
                                                <a href="{{ route('sales.invoice', $return->sale->id) }}" target="_blank" class="fw-bold text-primary text-decoration-none">
                                                    {{ $return->sale->invoice_no ?? ('#' . $return->sale->id) }}
                                                    <i class="fas fa-external-link-alt small ms-1"></i>
                                                </a>
                                            @else
                                                N/A
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Return Date:</td>
                                        <td>{{ \Carbon\Carbon::parse($return->return_date)->format('d/m/Y') }}</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Customer:</td>
                                        <td>{{ $return->customer->customer_name ?? $return->customer->name ?? 'N/A' }}</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Warehouse:</td>
                                        <td>{{ $return->warehouse->warehouse_name ?? 'N/A' }}</td>
                                    </tr>
                                </table>
                            </div>
                            <div class="col-md-6">
                                <h6 class="text-muted text-uppercase small mb-3">Return Financial Summary</h6>
                                <table class="table table-sm">
                                    <tr>
                                        <td class="fw-bold">Bill Amount:</td>
                                        <td class="text-end">{{ number_format($return->bill_amount, 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Item Discount:</td>
                                        <td class="text-end text-danger">-{{ number_format($return->item_discount, 2) }}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Extra Discount:</td>
                                        <td class="text-end text-danger">
                                            -{{ number_format($return->extra_discount ?? 0, 2) }}</td>
                                    </tr>
                                    <tr class="border-top">
                                        <td class="fw-bold">Net Return Amount:</td>
                                        <td class="text-end fw-bold text-primary">
                                            {{ number_format($return->net_amount, 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Refund Paid:</td>
                                        <td class="text-end text-success">{{ number_format($return->paid, 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Credited / Unrefunded:</td>
                                        <td class="text-end {{ $return->balance > 0 ? 'text-danger' : 'text-success' }}">
                                            {{ number_format($return->balance, 2) }}
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        @if ($return->sale)
                        <div class="p-3 mb-4 rounded-3 border bg-light">
                            <h6 class="text-muted text-uppercase small fw-bold mb-2">
                                <i class="fas fa-file-invoice-dollar me-1 text-primary"></i>
                                Linked Invoice Summary ({{ $return->sale->invoice_no }})
                            </h6>
                            <div class="row g-2 text-center">
                                <div class="col-6 col-md-2">
                                    <div class="p-2 bg-white rounded border">
                                        <small class="text-muted d-block">Original Invoice</small>
                                        <strong class="text-dark">Rs. {{ number_format((float)$return->sale->total_net, 2) }}</strong>
                                    </div>
                                </div>
                                <div class="col-6 col-md-2">
                                    <div class="p-2 bg-white rounded border">
                                        <small class="text-muted d-block">Total Returned</small>
                                        <strong class="text-danger">-Rs. {{ number_format($return->sale->returned_amount, 2) }}</strong>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="p-2 bg-white rounded border border-primary">
                                        <small class="text-muted d-block">Remaining Invoice Net</small>
                                        <strong class="text-primary">Rs. {{ number_format($return->sale->effective_net, 2) }}</strong>
                                    </div>
                                </div>
                                <div class="col-6 col-md-2">
                                    <div class="p-2 bg-white rounded border">
                                        <small class="text-muted d-block">Paid (Net Retained)</small>
                                        <strong class="text-success">Rs. {{ number_format($return->sale->net_paid, 2) }}</strong>
                                    </div>
                                </div>
                                <div class="col-12 col-md-3">
                                    <div class="p-2 bg-white rounded border">
                                        @if ($return->sale->return_credit > 0.001)
                                            <small class="text-muted d-block">Customer Credit</small>
                                            <strong class="text-info">Rs. {{ number_format($return->sale->return_credit, 2) }}</strong>
                                        @else
                                            <small class="text-muted d-block">Remaining Due</small>
                                            <strong class="{{ $return->sale->due_amount > 0.001 ? 'text-danger' : 'text-success' }}">
                                                Rs. {{ number_format($return->sale->due_amount, 2) }}
                                            </strong>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif

                        {{-- Return Items --}}
                        <h6 class="text-muted text-uppercase small mb-3">Returned Items</h6>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead class="bg-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Product</th>
                                        <th class="text-center">Boxes</th>
                                        <th class="text-center">Loose</th>
                                        <th class="text-center">Total Pieces</th>
                                        <th class="text-end">Price/Pc</th>
                                        <th class="text-end">Discount</th>
                                        <th class="text-end">Line Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($return->items as $index => $item)
                                        <tr>
                                            <td>{{ $index + 1 }}</td>
                                            <td>
                                                <strong>
                                                    @if(!empty($item->product_set_id))
                                                        [SET] {{ $item->productSet ? $item->productSet->name : ($item->product_name ?: 'Product Set') }}
                                                    @elseif(!empty($item->product_name))
                                                        {{ $item->product_name }}
                                                    @else
                                                        {{ $item->product->item_name ?? $item->product->product_name ?? 'N/A' }}
                                                    @endif
                                                </strong>
                                                @php
                                                    $variant = [];
                                                    if (!empty($item->color)) {
                                                        $b64Decoded = base64_decode($item->color, true);
                                                        if ($b64Decoded !== false) {
                                                            $json = json_decode($b64Decoded, true);
                                                            if (is_array($json)) {
                                                                $variant = $json;
                                                            }
                                                        }
                                                        if (empty($variant)) {
                                                            $json = json_decode($item->color, true);
                                                            if (is_array($json)) {
                                                                $variant = $json;
                                                            }
                                                        }
                                                    }
                                                    $vName = $variant['name'] ?? '';
                                                    $vSize = $variant['size'] ?? ($variant['size_val'] ?? '-');
                                                    $vColor = $variant['color'] ?? ($variant['color_val'] ?? '-');
                                                @endphp
                                                @if (!empty($vName))
                                                    <span class="badge bg-light text-dark border ms-1">{{ $vName }} ({{ $vSize }} | {{ $vColor }})</span>
                                                @endif
                                                <br>
                                                <small class="text-muted">{{ !empty($item->product_set_id) ? ($item->productSet->code ?? '') : ($item->product->item_code ?? $item->product->product_code ?? '') }}</small>
                                            </td>
                                            <td class="text-center">{{ number_format($item->boxes, 2) }}</td>
                                            <td class="text-center">{{ $item->loose_pieces }}</td>
                                            <td class="text-center fw-bold">{{ number_format($item->qty, 2) }}</td>
                                            <td class="text-end">{{ number_format($item->price, 2) }}</td>
                                            <td class="text-end text-danger">{{ number_format($item->item_discount, 2) }}
                                            </td>
                                            <td class="text-end fw-bold">{{ number_format($item->line_total, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($return->remarks)
                            <div class="mt-4">
                                <h6 class="text-muted text-uppercase small mb-2">Remarks</h6>
                                <p class="border-start border-4 border-primary ps-3 mb-0">{{ $return->remarks }}</p>
                            </div>
                        @endif

                    </div>
                </div>

            </div>
        </div>
    </div>
@endsection
