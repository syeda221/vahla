@extends('admin_panel.layout.app')
@section('content')
    <style>
        .btn-sm i.fa-toggle-on {
            color: green;
            font-size: 20px;
        }

        .btn-sm i.fa-toggle-off {
            color: gray;
            font-size: 20px;
        }
    </style>

    <div class="main-content">
        <div class="main-content-inner">
            <div class="container">
                <h3>Customer List</h3>
                <a href="{{ route('customers.inactive') }}" class="btn btn-secondary mb-3 float-end">View Inactive
                    Customers</a>

                @can('customers.create')
                    <a href="{{ route('customers.create') }}" class="btn btn-primary mb-3">+ Add New Customer</a>
                @endcan
                @can('customers.view')
                    <a href="{{ route('customers.ledger') }}" class="btn btn-primary mb-3">Ledger</a>
                    <a href="{{ route('customer.payments') }}" class="btn btn-primary mb-3">payment</a>
                @endcan

                @if (session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                <div class="row mb-3">
                    <div class="col-md-5">
                        <div class="input-group">
                            <span class="input-group-text"><i class="fa fa-search"></i></span>
                            <input type="text" id="customerLiveSearch" class="form-control"
                                placeholder="Search by customer name, ID, or mobile...">
                            <button type="button" id="clearCustomerSearch" class="btn btn-outline-secondary d-none"
                                title="Clear">&times;</button>
                        </div>
                    </div>
                </div>

                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th>Customer ID</th>
                            <th>Name</th>
                            <th>Mobile</th>
                            <th>Credit Limit</th>
                            <th>Status</th>
                            <th>Source</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="customerTableBody">
                        @foreach ($customers as $customer)
                            <tr>
                                <td>{{ $customer->customer_id }}</td>
                                <td>{{ $customer->customer_name }}</td>
                                <td>{{ $customer->mobile }}</td>
                                <td>{{ $customer->balance_range == 0 ? 'Unlimited' : number_format($customer->balance_range, 0) }}</td>
                                <td>{{ $customer->status }}</td>
                                <td>
                                    @php
                                        $source = $customer->source ?? 'Manual';
                                    @endphp
                                    @if($source === 'Website')
                                        <span class="badge bg-success">Website</span>
                                    @elseif($source === 'Both')
                                        <span class="badge bg-info text-dark">Both</span>
                                    @else
                                        <span class="badge bg-secondary">Manual</span>
                                    @endif
                                </td>
                                <td>
                                    @include('admin_panel.partials.action_buttons', [
                                        'editRoute' => route('customers.edit', $customer->id),
                                        'deleteRoute' => route('customers.destroy', $customer->id),
                                        'editIsLink' => true,
                                        'permissions' => [
                                            'edit' => 'customers.edit',
                                            'delete' => 'customers.delete',
                                        ],
                                        'dataId' => $customer->id,
                                    ])

                                    @can('customers.edit')
                                        <a href="{{ route('customers.toggleStatus', $customer->id) }}"
                                            class="btn btn-sm {{ $customer->status === 'active' ? 'btn-dark' : 'btn-secondary' }}"
                                            title="Toggle Status">
                                            <i
                                                class="fa-solid {{ $customer->status === 'active' ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i>
                                        </a>
                                    @endcan
                                    @can('customers.view')
                                        <a href="{{ route('customer.payments') }}" class="btn btn-sm btn-info">Payments</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                        <tr id="noCustomerMatchRow" class="d-none">
                            <td colspan="7" class="text-center text-muted py-3">No matching customers found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('customerLiveSearch');
            const clearBtn = document.getElementById('clearCustomerSearch');
            const tbody = document.getElementById('customerTableBody');
            const noMatchRow = document.getElementById('noCustomerMatchRow');

            if (!searchInput || !tbody) return;

            function filterCustomers() {
                const query = searchInput.value.trim().toLowerCase();
                clearBtn.classList.toggle('d-none', query === '');

                const rows = tbody.querySelectorAll('tr:not(#noCustomerMatchRow)');
                let visibleCount = 0;

                rows.forEach(function(row) {
                    const custId = (row.cells[0]?.textContent || '').toLowerCase();
                    const name = (row.cells[1]?.textContent || '').toLowerCase();
                    const mobile = (row.cells[2]?.textContent || '').toLowerCase();
                    const match = !query || name.includes(query) || custId.includes(query) || mobile.includes(query);
                    row.style.display = match ? '' : 'none';
                    if (match) visibleCount++;
                });

                if (noMatchRow) {
                    noMatchRow.classList.toggle('d-none', visibleCount > 0 || rows.length === 0);
                }
            }

            searchInput.addEventListener('input', filterCustomers);
            clearBtn.addEventListener('click', function() {
                searchInput.value = '';
                filterCustomers();
                searchInput.focus();
            });
        });
    </script>
@endsection
