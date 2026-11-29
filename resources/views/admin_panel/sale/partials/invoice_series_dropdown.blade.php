@php
    $seriesCollection = $allSeries ?? collect();
    $curPref = strtoupper((string) ($activePrefix ?? 'INV'));
@endphp
<button class="btn btn-prefix dropdown-toggle d-flex align-items-center gap-1"
        type="button"
        id="btnInvoicePrefix"
        data-toggle="dropdown"
        data-bs-toggle="dropdown"
        aria-haspopup="true"
        aria-expanded="false"
        title="Click to choose series">
    <span id="activePrefixLabel">{{ $curPref }}</span>
    <i class="fas fa-caret-down" style="font-size: 0.72rem; opacity: 0.85;"></i>
</button>
<ul class="dropdown-menu shadow-lg p-1 border-0" id="dropdownInvoiceSeriesList" aria-labelledby="btnInvoicePrefix" style="min-width: 220px; font-size: 0.82rem; z-index: 1050;">
    <li class="dropdown-header py-1 text-uppercase fw-bold text-muted small" style="font-size: 10px; letter-spacing: 0.5px;">Choose Series</li>
    @foreach($seriesCollection as $sObj)
        @php
            $p = strtoupper((string) ($sObj->prefix ?? 'INV'));
            $nextNo = $sObj->next_number ?? 1;
            $pad = $sObj->padding ?? 4;
            $isActive = ($curPref === $p);
        @endphp
        <li>
            <a class="dropdown-item fw-bold py-2 px-3 d-flex align-items-center justify-content-between {{ $isActive ? 'text-primary active bg-light' : 'text-dark' }}"
               href="javascript:void(0)"
               data-prefix="{{ $p }}"
               data-next="{{ $nextNo }}"
               data-padding="{{ $pad }}">
                <div class="d-flex align-items-center gap-2">
                    @if($isActive)
                        <i class="fas fa-check-circle text-primary"></i>
                    @else
                        <i class="far fa-circle text-muted" style="font-size: 11px;"></i>
                    @endif
                    <div>
                        <span class="badge bg-primary text-white font-monospace px-2 py-1 me-1">{{ $p }}</span>
                        <span class="small fw-semibold">{{ $p }} Series</span>
                    </div>
                </div>
                <span class="text-muted small font-monospace">({{ $pad }}d)</span>
            </a>
        </li>
    @endforeach
    <li><hr class="dropdown-divider m-0"></li>
    <li>
        <a class="dropdown-item fw-bold py-2 px-3 text-success text-center" href="javascript:void(0)" id="btnOpenAddSeriesModal">
            <i class="fas fa-plus me-1"></i> Add
        </a>
    </li>
</ul>
