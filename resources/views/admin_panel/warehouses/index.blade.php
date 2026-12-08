@extends('admin_panel.layout.app')
@section('content')
    <div class="main-content">
        <div class="main-content-inner">
            <div class="container-fluid">

                <div class="page-header row">
                    <div class="page-title col-lg-6">
                        <h4>Warehouse List</h4>
                        <h6>Manage Warehouses</h6>
                    </div>
                    <div class="page-btn d-flex justify-content-end col-lg-6">
                        @can('warehouse.create')
                            <button type="button" class="btn btn-outline-primary mb-2" data-toggle="modal" data-target="#warehouseModal"
                                onclick="clearWarehouse()">Add Warehouse</button>
                        @endcan
                    </div>
                </div>

                <div class="card">
                    <div class="card-body">
                        {{-- @if (session()->has('success'))
                            <div class="alert alert-success"><strong>Success!</strong> {{ session('success') }}</div>
                        @endif --}}

                        <table class="table datanew">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Created By</th>
                                    <th>Name</th>
                                    <th>Zone / District</th>
                                    <th>Location</th>
                                    <th>Remarks</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($warehouses as $key => $w)
                                    <tr>
                                        <td>{{ $key + 1 }}</td>
                                        <td>{{ $w->user->name ?? 'System' }}</td>
                                        <td>{{ $w->warehouse_name }}</td>
                                        <td>
                                            @if ($w->zone)
                                                <span class="badge bg-info text-dark">{{ $w->zone->zone }}</span>
                                            @else
                                                <span class="text-muted small">General / Unlinked</span>
                                            @endif
                                        </td>
                                        <td>{{ $w->location }}</td>
                                        <td>{{ $w->remarks }}</td>
                                        <td>
                                            @can('warehouse.edit')
                                                <button type="button" class="btn btn-primary btn-sm edit-warehouse-btn"
                                                    data-id="{{ $w->id }}" data-name="{{ $w->warehouse_name }}"
                                                    data-zone-id="{{ $w->zone_id ?? '' }}"
                                                    data-location="{{ $w->location }}" data-remarks="{{ $w->remarks }}"
                                                    data-toggle="modal" data-target="#warehouseModal">
                                                    Edit
                                                </button>
                                            @endcan
                                            @can('warehouse.delete')
                                                <button type="button" class="btn btn-danger btn-sm delete-btn"
                                                    data-url="{{ url('warehouse/delete/' . $w->id) }}"
                                                    data-msg="Are you sure you want to delete this warehouse?" data-method="get"
                                                    onclick="logoutAndDeleteFunction(this)">
                                                    Delete
                                                </button>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                    </div>
                </div>

            </div>
        </div>
    </div>

    <div class="modal fade" id="warehouseModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog">
            <form action="{{ url('warehouse/store') }}" method="POST">
                @csrf
                <input type="hidden" name="id" id="warehouse_id">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Add/Edit Warehouse</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-2"><input class="form-control" name="warehouse_name" id="warehouse_name"
                                placeholder="Name" required></div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-muted mb-1">Zone / District (Optional)</label>
                            <select class="form-control" name="zone_id" id="warehouse_zone_id">
                                <option value="">-- General / Main Warehouse --</option>
                                @foreach ($zones as $z)
                                    <option value="{{ $z->id }}">{{ $z->zone }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2 d-none"><input class="form-control" name="creater_id" id=""
                                value="{{ Auth()->user()->id }}" placeholder="Name" required></div>
                        <div class="mb-2"><input class="form-control" name="location" id="location"
                                placeholder="Location"></div>
                        <div class="mb-2">
                            <textarea class="form-control" name="remarks" id="remarks" placeholder="Remarks"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        @canany(['warehouse.create', 'warehouse.edit'])
                            <button type="submit" class="btn btn-primary">Save</button>
                        @endcanany
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

{{-- @push('scripts') --}}
@section('js')
    
    @if (session('success'))
        <script>
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: "{{ session('success') }}",
                timer: 3000,
                showConfirmButton: false
            });
        </script>
    @endif
    <script>
        function clearWarehouse() {
            $('#warehouse_id').val('');
            $('#warehouse_name').val('');
            $('#warehouse_zone_id').val('');
            $('#location').val('');
            $('#remarks').val('');
        }

        // Handle Edit button click
        $(document).on('click', '.edit-warehouse-btn', function() {
            $('#warehouse_id').val($(this).data('id'));
            $('#warehouse_name').val($(this).data('name'));
            $('#warehouse_zone_id').val($(this).data('zone-id') || '');
            $('#location').val($(this).data('location'));
            $('#remarks').val($(this).data('remarks'));
        });


        $('.datanew').DataTable();
    </script>
    {{-- @endpush --}}
@endsection
