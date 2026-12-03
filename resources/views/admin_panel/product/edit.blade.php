@extends('admin_panel.layout.app')

@section('content')
    {{-- External Resources --}}
    <link href="{{ asset('assets/vendors/bootstrap5/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/vendors/select2/css/select2.min.css') }}" rel="stylesheet" />
    <link rel="stylesheet" href="{{ asset('assets/fonts/inter/inter.css') }}">

    <style>
        :root {
            --primary: #4f46e5;
            --primary-hover: #4338ca;
            --primary-light: #eef2ff;
            --bg-body: #f1f5f9;
            --bg-card: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --radius-md: 10px;
            --radius-lg: 16px;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-body);
            color: var(--text-main);
        }

        .page-container {
            max-width: 1350px;
            margin: 0 auto;
            padding: 15px;
        }

        .section-card {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.06);
            border: 1px solid var(--border-color);
            margin-bottom: 20px;
        }

        .card-header-pro {
            padding: 12px 20px;
            border-bottom: 1px solid var(--border-color);
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-top-left-radius: var(--radius-lg);
            border-top-right-radius: var(--radius-lg);
        }

        .card-title-pro {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
        }

        .card-body-pro {
            padding: 20px;
        }

        /* --- Form Styling --- */
        .form-label-pro {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 4px;
            letter-spacing: 0.02em;
            display: block;
        }

        .form-control-pro {
            display: block;
            width: 100%;
            padding: 8px 12px;
            font-size: 0.88rem;
            font-weight: 500;
            color: var(--text-main);
            background-color: #fff;
            background-clip: padding-box;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
        }

        .form-control-pro:focus {
            border-color: var(--primary);
            outline: 0;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }

        .form-select-pro {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 0.75rem center;
            background-size: 16px 12px;
        }

        /* --- Image Uploader --- */
        .img-uploader {
            width: 100%;
            border: 2px dashed #cbd5e1;
            border-radius: var(--radius-md);
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: all 0.2s;
        }

        .img-uploader:hover {
            border-color: var(--primary);
            background: var(--primary-light);
        }

        .img-uploader img {
            max-width: 100%;
            object-fit: contain;
            padding: 5px;
        }

        .stock-summary-pill {
            background: #f8fafc;
            border: 1px solid var(--border-color);
            border-radius: 999px;
            padding: 4px 12px;
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--text-muted);
        }

        .carton-price-badge {
            font-size: 0.72rem;
            font-weight: 700;
            margin-top: 3px;
        }

        .mobile-action-bar {
            display: none;
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            z-index: 1050;
            background: #fff;
            border-top: 1px solid var(--border-color);
            padding: 12px 16px;
            box-shadow: 0 -4px 20px rgba(0,0,0,0.1);
            gap: 10px;
        }

        @media (max-width: 767px) {
            body { padding-bottom: 80px; }
            .page-container { padding: 12px; }
            .mobile-action-bar { display: flex; }
            .desktop-action-bar { display: none !important; }
            .card-body-pro { padding: 14px; }
            .card-header-pro { padding: 10px 14px; }
        }

        @media (min-width: 768px) and (max-width: 991px) {
            .card-body-pro .col-md-3 { flex: 0 0 50%; max-width: 50%; }
        }
    </style>

    <div class="page-container">

        {{-- Page Title --}}
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="d-flex align-items-center gap-3">
                <a href="{{ route('product') }}" class="btn btn-white border shadow-sm rounded-circle p-0" style="width: 36px; height: 36px; display: grid; place-items: center;">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <div>
                    <h5 class="fw-bold mb-0 text-dark">Edit Product</h5>
                    <small class="text-muted" style="font-size:0.8rem;">Update item settings and stock values</small>
                </div>
            </div>
        </div>

        <form id="productForm" action="{{ route('product.update', $product->id) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <input type="hidden" name="simple_product" value="1">

            <div class="row g-3">
                <div class="col-12">

                    {{-- CARD 1: Identity, Stock & Pricing --}}
                    <div class="section-card">
                        <div class="card-header-pro">
                            <h5 class="card-title-pro"><i class="fas fa-tag text-primary"></i> Product Identity</h5>
                        </div>
                        <div class="card-body-pro">
                            <div class="row g-3">

                                {{-- Sub-grid for left content, image on the right --}}
                                <div class="col-md-9">
                                    <div class="row g-3">
                                        <div class="col-md-8">
                                            <label class="form-label-pro">Product Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control-pro fs-6 fw-bold" name="product_name" required value="{{ $product->item_name }}" placeholder="e.g. Ceramic Floor Tile 60x60">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label-pro">Barcode Auto-Gen</label>
                                            <div class="d-flex">
                                                <input type="text" class="form-control-pro" id="barcodeInput" name="barcode_path" value="{{ $product->barcode_path }}" style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                                <button type="button" class="btn btn-light border px-3" id="generateBarcodeBtn" title="Generate Barcode" style="border-left: 0; border-top-left-radius: 0; border-bottom-left-radius: 0; border-top-right-radius: var(--radius-md); border-bottom-right-radius: var(--radius-md);"><i class="fas fa-magic"></i></button>
                                            </div>
                                        </div>

                                        <div class="col-md-3">
                                            <label class="form-label-pro">Category <span class="text-danger">*</span></label>
                                            <div class="d-flex gap-1">
                                                <select class="form-select form-control-pro form-select-pro" id="category-dropdown" name="category_id" required>
                                                    <option value="">Select...</option>
                                                    @foreach ($categories as $cat)
                                                        <option value="{{ $cat->id }}" {{ $product->category_id == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="button" class="btn btn-light border px-2 shadow-sm" data-toggle="modal" data-target="#categoryModal">+</button>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label-pro">Sub Category</label>
                                            <div class="d-flex gap-1">
                                                <select class="form-select form-control-pro form-select-pro" id="subcategory-dropdown" name="sub_category_id">
                                                    <option value="">Select...</option>
                                                    @foreach ($subcategories as $subCat)
                                                        @if ($subCat->category_id == $product->category_id)
                                                            <option value="{{ $subCat->id }}" {{ $product->sub_category_id == $subCat->id ? 'selected' : '' }}>{{ $subCat->name }}</option>
                                                        @endif
                                                    @endforeach
                                                </select>
                                                <button type="button" class="btn btn-light border px-2 shadow-sm" data-toggle="modal" data-target="#subcategoryModal">+</button>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label-pro">Brand <span class="text-danger">*</span></label>
                                            <div class="d-flex gap-1">
                                                <select class="form-select form-control-pro form-select-pro" name="brand_id" required>
                                                    <option value="">Select...</option>
                                                    @foreach ($brands as $brand)
                                                        <option value="{{ $brand->id }}" {{ $product->brand_id == $brand->id ? 'selected' : '' }}>{{ $brand->name }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="button" class="btn btn-light border px-2 shadow-sm" data-toggle="modal" data-target="#brandModal">+</button>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label-pro">Unit</label>
                                            <select class="form-select form-control-pro form-select-pro fw-bold" name="size_mode" id="unit-dropdown">
                                                <option value="by_pieces" {{ $product->size_mode == 'by_pieces' ? 'selected' : '' }}>Pcs</option>
                                                <option value="by_cartons" {{ $product->size_mode == 'by_cartons' ? 'selected' : '' }}>Carton</option>
                                                <option value="by_bandal" {{ $product->size_mode == 'by_bandal' ? 'selected' : '' }}>Bundal</option>
                                                <option value="by_meter" {{ $product->size_mode == 'by_meter' ? 'selected' : '' }}>Meter</option>
                                                <option value="by_feet" {{ $product->size_mode == 'by_feet' ? 'selected' : '' }}>Ft (Feet)</option>
                                                <option value="by_kg" {{ $product->size_mode == 'by_kg' ? 'selected' : '' }}>Kg</option>
                                                <option value="by_gm" {{ $product->size_mode == 'by_gm' ? 'selected' : '' }}>Gm</option>
                                                <option value="by_ton" {{ $product->size_mode == 'by_ton' ? 'selected' : '' }}>Ton</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                {{-- Image Uploader side-by-side (Right) --}}
                                <div class="col-md-3">
                                    <label class="form-label-pro">Product Image</label>
                                    <input type="file" id="imageInput" name="image" class="d-none" accept="image/*">
                                    <div class="img-uploader" style="height: 110px;" onclick="document.getElementById('imageInput').click()">
                                        <button type="button" id="clearImageBtn" class="btn btn-danger btn-sm position-absolute top-0 end-0 m-1 {{ $product->image ? '' : 'd-none' }} rounded-circle" style="width:20px;height:20px;padding:0;z-index:10; font-size:12px; line-height:1;">&times;</button>
                                        @if($product->image)
                                            <img id="preview" src="{{ asset('uploads/products/' . $product->image) }}" style="max-height: 100px;">
                                            <div id="uploadPlaceholder" class="text-center p-2 d-none">
                                                <i class="fas fa-camera fs-3 text-primary"></i>
                                                <div class="fw-bold" style="font-size: 11px;">Upload</div>
                                            </div>
                                        @else
                                            <img id="preview" class="d-none" style="max-height: 100px;">
                                            <div id="uploadPlaceholder" class="text-center p-2">
                                                <i class="fas fa-camera fs-3 text-primary"></i>
                                                <div class="fw-bold" style="font-size: 11px;">Upload</div>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                {{-- Simple Product Stock & Pricing Section --}}
                                <div class="col-12 mt-3 pt-3 border-top">
                                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                        <h6 class="form-label-pro text-primary mb-0">
                                            <i class="fas fa-boxes me-1"></i>Stock, Pricing &amp; Inventory
                                        </h6>
                                        <div class="stock-summary-pill">
                                            Initial Stock: <strong class="text-primary" id="total_stock_display">0</strong> <span id="total_stock_unit">Pcs</span>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        {{-- Carton / Bundal Stock Fields --}}
                                        <div class="col-6 col-md-2 carton-only-col d-none">
                                            <label class="form-label-pro text-primary" id="ppb_label">Pcs / Carton <span class="text-danger">*</span></label>
                                            <input type="number" class="form-control-pro fw-bold text-primary" name="pieces_per_box" id="pieces_per_box" min="1" value="{{ $product->pieces_per_box > 0 ? $product->pieces_per_box : 1 }}" placeholder="e.g. 6">
                                        </div>
                                        <div class="col-6 col-md-2 carton-only-col d-none">
                                            <label class="form-label-pro text-primary" id="boxes_label">Initial Stock (Cartons)</label>
                                            <input type="number" class="form-control-pro fw-bold text-primary text-center" name="boxes_quantity" id="boxes_quantity" step="any" min="0" value="{{ $product->boxes_quantity ?? 0 }}" placeholder="0">
                                        </div>
                                        <div class="col-6 col-md-2 carton-only-col d-none">
                                            <label class="form-label-pro text-warning">Loose Pieces</label>
                                            <input type="number" class="form-control-pro text-center" name="loose_pieces" id="loose_pieces" min="0" value="{{ $product->loose_pieces ?? 0 }}" placeholder="0">
                                        </div>

                                        {{-- Piece / Weight / Length Stock Field --}}
                                        <div class="col-6 col-md-2 piece-only-col">
                                            <label class="form-label-pro text-primary" id="piece_qty_label">Initial Stock (Pcs)</label>
                                            <input type="number" class="form-control-pro fw-bold text-primary text-center" name="piece_quantity" id="piece_quantity" step="any" min="0" value="{{ $product->piece_quantity ?? 0 }}" placeholder="0">
                                        </div>

                                        {{-- Pricing --}}
                                        <div class="col-6 col-md-2">
                                            <label class="form-label-pro text-success">
                                                <span id="sale_price_label">Sale Price</span> <span class="text-danger">*</span>
                                            </label>
                                            <input type="number" class="form-control-pro fw-bold text-success" name="sale_price_per_box" id="sale_price_per_box" step="any" min="0" value="{{ $product->sale_price_per_piece ?: $product->sale_price_per_box }}" placeholder="0.00" required>
                                            <div class="carton-price-badge text-primary d-none" id="carton_sale_badge">
                                                <span class="ctn-badge-prefix">Ctn</span>: <span id="ctn_sale_val">0.00</span>
                                            </div>
                                        </div>

                                        <div class="col-6 col-md-2">
                                            <label class="form-label-pro text-info" id="wholesale_price_label">Wholesale Price</label>
                                            <input type="number" class="form-control-pro fw-bold text-info" name="wholesale_price" id="wholesale_price" step="any" min="0" value="{{ $product->wholesale_price ?? 0 }}" placeholder="0.00">
                                            <div class="carton-price-badge text-secondary d-none" id="carton_wsale_badge">
                                                <span class="ctn-badge-prefix">Ctn</span>: <span id="ctn_wsale_val">0.00</span>
                                            </div>
                                        </div>

                                        <div class="col-6 col-md-2">
                                            <label class="form-label-pro text-secondary">
                                                <span id="purch_price_label">Purchase Price</span> <span class="text-danger">*</span>
                                            </label>
                                            <input type="number" class="form-control-pro" name="purchase_price_per_piece" id="purchase_price_per_piece" step="any" min="0" value="{{ $product->purchase_price_per_piece ?? 0 }}" placeholder="0.00" required>
                                            <div class="carton-price-badge text-success d-none" id="carton_purch_badge">
                                                <span class="ctn-badge-prefix">Ctn</span>: <span id="ctn_purch_val">0.00</span>
                                            </div>
                                        </div>

                                        <div class="col-6 col-md-2">
                                            <label class="form-label-pro">Sale Disc (%)</label>
                                            <input type="number" class="form-control-pro" name="sale_discount_percent" id="sale_discount_percent" step="0.01" min="0" max="100" value="{{ $product->sale_discount_percent ?? 0 }}" placeholder="0">
                                        </div>

                                        <div class="col-6 col-md-2">
                                            <label class="form-label-pro">Purch Disc (%)</label>
                                            <input type="number" class="form-control-pro" name="purchase_discount_percent" id="purchase_discount_percent" step="0.01" min="0" max="100" value="{{ $product->purchase_discount_percent ?? 0 }}" placeholder="0">
                                        </div>

                                        <div class="col-6 col-md-2">
                                            <label class="form-label-pro text-danger" id="alert_label">Low Stock Alert</label>
                                            <input type="number" class="form-control-pro border-danger" name="alert_carton_quantity" id="alert_carton_quantity" min="0" value="{{ $product->alert_carton_quantity ?? 0 }}" placeholder="0">
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>

                    {{-- INLINE ACTIONS ROW --}}
                    <div class="d-flex justify-content-end align-items-center bg-white p-3 rounded shadow-sm border mb-4 gap-2 desktop-action-bar">
                        <a href="{{ route('product') }}" class="btn btn-outline-secondary px-4 py-2" style="border-radius: var(--radius-md); font-size: 0.9rem;">Cancel</a>
                        <button type="submit" id="desktopSubmitBtn" class="btn btn-primary px-5 py-2 fw-bold" style="background: var(--primary); border: none; border-radius: var(--radius-md); font-size: 0.9rem;">
                            <i class="fas fa-check-circle me-1"></i> UPDATE PRODUCT
                        </button>
                    </div>

                </div>
            </div>

            {{-- HIDDEN BY-SIZE FORM CONTROLS FOR BACKWARD COMPATIBILITY --}}
            <div style="display:none !important;">
                <input type="number" name="height" id="height" step="0.01" value="{{ $product->height ?? 0 }}">
                <input type="number" name="width" id="width" step="0.01" value="{{ $product->width ?? 0 }}">
                <input type="number" name="weight_per_piece" id="weight_per_piece" step="0.0001" value="{{ $product->weight_per_piece ?? 0 }}">
                <input type="number" name="price_per_m2" id="price_per_m2" step="0.01" value="{{ $product->price_per_m2 ?? 0 }}">
                <input type="number" name="purchase_price_per_m2" id="purchase_price_per_m2" step="0.01" value="{{ $product->purchase_price_per_m2 ?? 0 }}">
            </div>

        </form>

        {{-- Modals --}}
        <div id="categoryModal" class="modal fade" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-md);">
                    <form action="{{ route('store.category') }}" method="POST">
                        @csrf
                        <div class="modal-header border-0 pb-0">
                            <h6 class="modal-title fw-bold">New Category</h6>
                            <button type="button" class="btn-close" data-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="page" value="product_page">
                            <div class="mb-3">
                                <label class="form-label-pro">Category Name</label>
                                <input type="text" name="name" class="form-control-pro" required placeholder="e.g. Ceramics">
                            </div>
                            <button type="submit" class="btn btn-primary w-100 rounded-pill">Create Category</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div id="subcategoryModal" class="modal fade" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-md);">
                    <form action="{{ route('store.subcategory') }}" method="POST">
                        @csrf
                        <div class="modal-header border-0 pb-0">
                            <h6 class="modal-title fw-bold">New Subcategory</h6>
                            <button type="button" class="btn-close" data-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="page" value="product_page">
                            <div class="mb-3">
                                <label class="form-label-pro">Parent Category</label>
                                <select name="category_id" class="form-select form-control-pro">
                                    @foreach ($categories as $c)
                                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label-pro">Name</label>
                                <input type="text" name="name" class="form-control-pro" required placeholder="e.g. Floor Tiles">
                            </div>
                            <button type="submit" class="btn btn-primary w-100 rounded-pill">Create Subcategory</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Brand Modal --}}
        <div id="brandModal" class="modal fade" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-md);">
                    <form action="{{ route('store.Brand') }}" method="POST">
                        @csrf
                        <div class="modal-header border-0 pb-0">
                            <h6 class="modal-title fw-bold">New Brand</h6>
                            <button type="button" class="btn-close" data-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="page" value="product_page">
                            <div class="mb-3">
                                <label class="form-label-pro">Brand Name</label>
                                <input type="text" name="name" class="form-control-pro" required placeholder="e.g. Johnson">
                            </div>
                            <button type="submit" class="btn btn-primary w-100 rounded-pill">Create Brand</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>

    {{-- MOBILE STICKY ACTION BAR --}}
    <div class="mobile-action-bar">
        <a href="{{ route('product') }}" class="btn btn-outline-secondary fw-semibold" style="flex:1;border-radius:10px;height:46px;display:flex;align-items:center;justify-content:center;font-size:15px;">
            <i class="fas fa-times me-2"></i>Cancel
        </a>
        <button type="button" id="mobileSubmitBtn" onclick="document.getElementById('productForm').requestSubmit()" style="flex:2;background:linear-gradient(135deg,#5B4CF7,#4338ca);border:none;border-radius:10px;height:46px;color:#fff;font-weight:700;font-size:15px;display:flex;align-items:center;justify-content:center;gap:8px;">
            <i class="fas fa-check-circle"></i> Update Product
        </button>
    </div>
@endsection

@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const unitDropdown = document.getElementById('unit-dropdown');
            const form = document.getElementById('productForm');

            const ppbInput = document.getElementById('pieces_per_box');
            const boxesInput = document.getElementById('boxes_quantity');
            const looseInput = document.getElementById('loose_pieces');
            const pieceQtyInput = document.getElementById('piece_quantity');
            const saleInput = document.getElementById('sale_price_per_box');
            const wholesaleInput = document.getElementById('wholesale_price');
            const purchInput = document.getElementById('purchase_price_per_piece');
            const weightInput = document.getElementById('weight_per_piece');

            const unitShortLabels = {
                by_pieces: 'Pcs',
                by_cartons: 'Pcs',
                by_bandal: 'Pcs',
                by_meter: 'Meter',
                by_feet: 'Ft',
                by_kg: 'Kg',
                by_gm: 'Gm',
                by_ton: 'Ton'
            };

            function updateUnitUI() {
                const mode = unitDropdown ? unitDropdown.value : 'by_pieces';
                const isCarton = (mode === 'by_cartons' || mode === 'by_bandal');
                const isBundal = (mode === 'by_bandal');
                const packWord = isBundal ? 'Bundal' : 'Carton';
                const packShort = isBundal ? 'Bndl' : 'Ctn';

                document.querySelectorAll('.carton-only-col').forEach(el => {
                    el.classList.toggle('d-none', !isCarton);
                });
                document.querySelectorAll('.piece-only-col').forEach(el => {
                    el.classList.toggle('d-none', isCarton);
                });

                if (ppbInput) {
                    ppbInput.required = isCarton;
                    if (!isCarton) {
                        ppbInput.value = 1;
                    }
                }

                const unitText = unitShortLabels[mode] || 'Pcs';
                const pieceQtyLabel = document.getElementById('piece_qty_label');
                if (pieceQtyLabel) pieceQtyLabel.textContent = `Initial Stock (${unitText})`;

                const ppbLabel = document.getElementById('ppb_label');
                if (ppbLabel) ppbLabel.innerHTML = `Pcs / ${packWord} <span class="text-danger">*</span>`;

                const boxesLabel = document.getElementById('boxes_label');
                if (boxesLabel) boxesLabel.textContent = `Initial Stock (${packWord}s)`;

                const alertLabel = document.getElementById('alert_label');
                if (alertLabel) alertLabel.textContent = isCarton ? `Alert (${packWord}s)` : `Low Stock Alert`;

                const saleLabel = document.getElementById('sale_price_label');
                const wsLabel = document.getElementById('wholesale_price_label');
                const purchLabel = document.getElementById('purch_price_label');

                if (isCarton) {
                    if (saleLabel) saleLabel.textContent = 'Sale Price (1 Pc)';
                    if (wsLabel) wsLabel.textContent = 'Wholesale (1 Pc)';
                    if (purchLabel) purchLabel.textContent = 'Purch Price (1 Pc)';
                } else {
                    if (saleLabel) saleLabel.textContent = 'Sale Price';
                    if (wsLabel) wsLabel.textContent = 'Wholesale Price';
                    if (purchLabel) purchLabel.textContent = 'Purchase Price';
                }

                document.querySelectorAll('.ctn-badge-prefix').forEach(el => el.textContent = packShort);

                if (weightInput) {
                    if (mode === 'by_kg' && (!weightInput.value || parseFloat(weightInput.value) === 0)) {
                        weightInput.value = 1000;
                    } else if (mode === 'by_gm' && (!weightInput.value || parseFloat(weightInput.value) === 0)) {
                        weightInput.value = 1;
                    } else if (mode !== 'by_kg' && mode !== 'by_gm') {
                        weightInput.value = 0;
                    }
                }

                updateCalculations();
            }

            function updateCalculations() {
                const mode = unitDropdown ? unitDropdown.value : 'by_pieces';
                const isCarton = (mode === 'by_cartons' || mode === 'by_bandal');
                const ppb = Math.max(1, parseInt(ppbInput?.value || 1, 10) || 1);

                let totalStock = 0;
                if (isCarton) {
                    const boxesRaw = String(boxesInput?.value || '0');
                    const looseExtra = parseInt(looseInput?.value || 0, 10) || 0;
                    if (boxesRaw.includes('.')) {
                        const parts = boxesRaw.split('.');
                        const b = parseInt(parts[0] || 0, 10) || 0;
                        const l = parseInt(parts[1] || 0, 10) || 0;
                        totalStock = (b * ppb) + l + looseExtra;
                    } else {
                        const b = parseInt(boxesRaw, 10) || 0;
                        totalStock = (b * ppb) + looseExtra;
                    }
                } else {
                    totalStock = parseFloat(pieceQtyInput?.value || 0) || 0;
                }

                const totalEl = document.getElementById('total_stock_display');
                const unitEl = document.getElementById('total_stock_unit');
                if (totalEl) totalEl.textContent = Number.isInteger(totalStock) ? totalStock : totalStock.toFixed(2);
                if (unitEl) unitEl.textContent = unitShortLabels[mode] || 'Pcs';

                const saleVal = parseFloat(saleInput?.value || 0) || 0;
                const wsVal = parseFloat(wholesaleInput?.value || 0) || 0;
                const purchVal = parseFloat(purchInput?.value || 0) || 0;

                const saleBadge = document.getElementById('carton_sale_badge');
                const wsBadge = document.getElementById('carton_wsale_badge');
                const purchBadge = document.getElementById('carton_purch_badge');

                if (isCarton && ppb > 0) {
                    if (saleBadge) {
                        saleBadge.classList.remove('d-none');
                        document.getElementById('ctn_sale_val').textContent = (saleVal * ppb).toFixed(2);
                    }
                    if (wsBadge) {
                        wsBadge.classList.remove('d-none');
                        document.getElementById('ctn_wsale_val').textContent = (wsVal * ppb).toFixed(2);
                    }
                    if (purchBadge) {
                        purchBadge.classList.remove('d-none');
                        document.getElementById('ctn_purch_val').textContent = (purchVal * ppb).toFixed(2);
                    }
                } else {
                    if (saleBadge) saleBadge.classList.add('d-none');
                    if (wsBadge) wsBadge.classList.add('d-none');
                    if (purchBadge) purchBadge.classList.add('d-none');
                }
            }

            [ppbInput, boxesInput, looseInput, pieceQtyInput, saleInput, wholesaleInput, purchInput].forEach(el => {
                if (el) el.addEventListener('input', updateCalculations);
            });

            if (unitDropdown) {
                $(unitDropdown).on('change', updateUnitUI);
                updateUnitUI();
            }

            // Image Handler
            const imgInput = document.getElementById('imageInput');
            const preview = document.getElementById('preview');
            const ph = document.getElementById('uploadPlaceholder');
            const clr = document.getElementById('clearImageBtn');

            if (imgInput) {
                imgInput.addEventListener('change', function() {
                    if (this.files && this.files[0]) {
                        const r = new FileReader();
                        r.onload = (e) => {
                            if (preview) {
                                preview.src = e.target.result;
                                preview.classList.remove('d-none');
                            }
                            if (ph) ph.classList.add('d-none');
                            if (clr) clr.classList.remove('d-none');
                        };
                        r.readAsDataURL(this.files[0]);
                    }
                });
            }

            if (clr) {
                clr.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (imgInput) imgInput.value = '';
                    @if($product->image)
                        if (preview) {
                            preview.src = "{{ asset('uploads/products/' . $product->image) }}";
                            preview.classList.remove('d-none');
                        }
                        if (ph) ph.classList.add('d-none');
                    @else
                        if (preview) preview.classList.add('d-none');
                        if (ph) ph.classList.remove('d-none');
                        clr.classList.add('d-none');
                    @endif
                });
            }

            // Quick Add AJAX Handlers
            function handleQuickAdd(modalId, selectSelector) {
                $('#' + modalId + ' form').on('submit', function(e) {
                    e.preventDefault();
                    let modalForm = $(this);
                    let btn = modalForm.find('button[type="submit"]');
                    let originalText = btn.text();
                    btn.text('Saving...').prop('disabled', true);

                    $.ajax({
                        url: modalForm.attr('action'),
                        method: 'POST',
                        data: modalForm.serialize(),
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        success: function(res) {
                            if (res.success) {
                                $(selectSelector).append(new Option(res.name, res.id, true, true)).trigger('change');
                                $('#' + modalId).modal('hide');
                                modalForm[0].reset();
                                Swal.fire({icon: 'success', title: 'Added successfully', toast: true, position: 'top-end', showConfirmButton: false, timer: 1500});
                            }
                        },
                        error: function() {
                            Swal.fire({icon: 'error', title: 'Error', text: 'Something went wrong!'});
                        },
                        complete: function() {
                            btn.text(originalText).prop('disabled', false);
                        }
                    });
                });
            }

            handleQuickAdd('categoryModal', '#category-dropdown, #subcategoryModal select[name="category_id"]');
            handleQuickAdd('subcategoryModal', '#subcategory-dropdown');
            handleQuickAdd('brandModal', 'select[name="brand_id"]');

            // Category change -> get subcategories
            $('#category-dropdown').on('change', function() {
                var cid = $(this).val();
                if (cid) {
                    $.get('/get-subcategories/' + cid, function(d) {
                        $('#subcategory-dropdown').empty().append('<option value="">Select...</option>');
                        $.each(d, function(_, v) {
                            $('#subcategory-dropdown').append('<option value="' + v.id + '">' + v.name + '</option>');
                        });
                    });
                } else {
                    $('#subcategory-dropdown').empty().append('<option value="">Select...</option>');
                }
            });

            // Barcode auto-gen
            const barIn = document.getElementById('barcodeInput');
            const barBtn = document.getElementById('generateBarcodeBtn');
            const barcodeUrl = '{{ route('generate-barcode-image') }}';
            if (barBtn && barIn) {
                barBtn.addEventListener('click', () => fetch(barcodeUrl).then(r => r.json()).then(d => barIn.value = d.barcode_number));
            }

            // Form Submit handler
            if (form) {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();

                    const btn = document.getElementById('desktopSubmitBtn') || form.querySelector('button[type="submit"]');
                    const mobileBtn = document.getElementById('mobileSubmitBtn');
                    const originalContent = btn ? btn.innerHTML : '';
                    const originalMobileContent = mobileBtn ? mobileBtn.innerHTML : '';

                    if (btn) {
                        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Updating...';
                        btn.disabled = true;
                    }
                    if (mobileBtn) {
                        mobileBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Updating...';
                        mobileBtn.disabled = true;
                    }

                    const formData = new FormData(form);
                    fetch(form.action, {
                        method: 'POST',
                        headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                        body: formData
                    })
                    .then(r => r.json().then(data => ({status: r.status, body: data})))
                    .then(({status, body}) => {
                        if (status === 200 || body.status === 'success') {
                            Swal.fire({
                                icon: 'success', title: 'Updated!',
                                text: 'Product updated successfully', timer: 1500, showConfirmButton: false
                            }).then(() => window.location.href = "{{ route('product') }}");
                        } else {
                            const msg = body.errors ? Object.values(body.errors).flat().join('<br>') : (body.message || 'Error');
                            Swal.fire({icon: 'error', title: 'Error', html: msg});
                        }
                    })
                    .catch(() => Swal.fire({icon: 'error', title: 'Error', text: 'Server Error'}))
                    .finally(() => {
                        if (btn) {
                            btn.innerHTML = originalContent;
                            btn.disabled = false;
                        }
                        if (mobileBtn) {
                            mobileBtn.innerHTML = originalMobileContent;
                            mobileBtn.disabled = false;
                        }
                    });
                });
            }
        });
    </script>
@endsection
