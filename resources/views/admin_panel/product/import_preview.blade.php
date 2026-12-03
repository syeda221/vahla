@extends('admin_panel.layout.app')
@section('title', 'Import Preview')

@section('content')
<div class="content-wrapper text-sm">
    <div class="content-header pb-2">
        <div class="container-fluid">
            <div class="row align-items-center mb-1">
                <div class="col-sm-6">
                    <h5 class="m-0 text-dark fw-bold">Import Products (Preview)</h5>
                </div>
                <div class="col-sm-6 text-right">
                    <a href="{{ route('product') }}" class="btn btn-outline-secondary btn-sm"><i class="las la-arrow-left"></i> Cancel</a>
                    @if(count($payload['products']) > 0)
                    <form action="{{ route('products.import.confirm') }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm"><i class="las la-check"></i> Confirm &amp; Import</button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            <div class="row">
                <div class="col-md-3 col-sm-6 col-12">
                    <div class="info-box shadow-sm">
                        <span class="info-box-icon bg-success"><i class="las la-plus"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Products to Create</span>
                            <span class="info-box-number">{{ $payload['preview_stats']['products_create'] }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 col-12">
                    <div class="info-box shadow-sm">
                        <span class="info-box-icon bg-info"><i class="las la-edit"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Products to Update</span>
                            <span class="info-box-number">{{ $payload['preview_stats']['products_update'] }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 col-12">
                    <div class="info-box shadow-sm">
                        <span class="info-box-icon bg-warning"><i class="las la-ban"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Skipped / Ignored</span>
                            <span class="info-box-number">{{ $payload['preview_stats']['ignored'] ?? 0 }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 col-12">
                    <div class="info-box shadow-sm">
                        <span class="info-box-icon bg-secondary"><i class="las la-database"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Master Data to Auto-create</span>
                            <span class="info-box-number">{{ $payload['preview_stats']['master_create'] }}</span>
                        </div>
                    </div>
                </div>
            </div>

            @if(isset($payload['errors']) && count($payload['errors']) > 0)
            <div class="alert alert-danger shadow-sm">
                <strong><i class="las la-times-circle"></i> Validation Errors ({{ count($payload['errors']) }}):</strong>
                <ul class="mb-0 mt-2" style="max-height: 150px; overflow-y: auto;">
                    @foreach($payload['errors'] as $error)
                        <li>Row {{ $error['row'] }}: {{ $error['msg'] }}</li>
                    @endforeach
                </ul>
                <div class="mt-2 text-sm fw-bold">Please fix these errors in your CSV file and upload again. (Rows with errors will be skipped if you proceed).</div>
            </div>
            @endif

            @if(count($payload['master_data']['categories']) > 0 || count($payload['master_data']['brands']) > 0)
            <div class="alert alert-warning shadow-sm">
                <strong><i class="las la-exclamation-triangle"></i> Notice:</strong> The following master data is missing and will be auto-created:<br>
                @if(count($payload['master_data']['categories']) > 0)
                    <strong>Categories:</strong> {{ implode(', ', $payload['master_data']['categories']) }}<br>
                @endif
                @if(count($payload['master_data']['brands']) > 0)
                    <strong>Brands:</strong> {{ implode(', ', $payload['master_data']['brands']) }}<br>
                @endif
            </div>
            @endif

            <div class="card shadow-sm border-0">
                <div class="card-header bg-white">
                    <h3 class="card-title fw-bold">Data Preview</h3>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover table-bordered mb-0" style="font-size:0.85rem;">
                        <thead class="bg-light">
                            <tr>
                                <th>Ref / Status</th>
                                <th>Product Name</th>
                                <th>Category / Brand</th>
                                <th>Unit</th>
                                <th class="text-end">Pcs/Box</th>
                                <th class="text-end">Stock</th>
                                <th class="text-end">Purch Price</th>
                                <th class="text-end">Sale Price</th>
                                <th class="text-end">Wholesale</th>
                                <th>Barcode</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($payload['products'] as $ref => $pData)
                                @php
                                    $exists = App\Models\Product::where('item_code', $ref)->exists();
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $ref }}</strong><br>
                                        @if($exists)
                                            <span class="badge bg-info">Update</span>
                                        @else
                                            <span class="badge bg-success">Create</span>
                                        @endif
                                    </td>
                                    <td class="fw-bold">{{ $pData['name'] }}</td>
                                    <td>
                                        <small class="text-muted">
                                            Cat: {{ $pData['category'] ?: '-' }}<br>
                                            Brand: {{ $pData['brand'] ?: '-' }}
                                        </small>
                                    </td>
                                    <td>{{ $pData['size_mode'] ?? 'by_pieces' }}</td>
                                    <td class="text-end">{{ $pData['pcs_per_carton'] ?? 1 }}</td>
                                    <td class="text-end fw-bold">{{ $pData['stock'] ?? 0 }}</td>
                                    <td class="text-end">{{ number_format((float)($pData['purch_price'] ?? 0), 2) }}</td>
                                    <td class="text-end fw-bold text-success">{{ number_format((float)($pData['sale_price'] ?? 0), 2) }}</td>
                                    <td class="text-end">{{ number_format((float)($pData['wholesale_price'] ?? 0), 2) }}</td>
                                    <td><code>{{ $pData['barcode'] ?: 'Auto' }}</code></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center py-4">No valid data found to import.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>
@endsection
