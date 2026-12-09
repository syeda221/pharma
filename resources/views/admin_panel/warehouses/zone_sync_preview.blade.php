<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zone Warehouses Sync Preview</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-1">Zone Warehouses Sync Preview</h3>
            <p class="text-muted mb-0">Har Zone ke liye dedicated Warehouse banane ka preview. Purane records (sales, profit/loss, bonuses) par koi asar nahi padega.</p>
        </div>
        <a href="{{ url('/warehouse') }}" class="btn btn-outline-secondary">Back to Warehouses</a>
    </div>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card border-primary">
                <div class="card-body">
                    <div class="text-muted small">Total Zones</div>
                    <div class="fs-4 fw-bold">{{ $preview->count() }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-success">
                <div class="card-body">
                    <div class="text-muted small">Naye Warehouses Banenge</div>
                    <div class="fs-4 fw-bold text-success">{{ $toCreateCount }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-secondary">
                <div class="card-body">
                    <div class="text-muted small">Already Exist (Skip Honge)</div>
                    <div class="fs-4 fw-bold text-secondary">{{ $skipCount }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center bg-white">
            <span class="fw-semibold">Preview Table</span>
            @if ($toCreateCount > 0)
                <form action="{{ route('warehouse.zone-sync.run') }}" method="POST" onsubmit="return confirm('Kya aap {{ $toCreateCount }} naye warehouses create karna chahte hain?');">
                    @csrf
                    <button type="submit" class="btn btn-primary">
                        Create {{ $toCreateCount }} Missing Warehouse(s)
                    </button>
                </form>
            @else
                <span class="badge bg-success">Sabhi Zones ke Warehouses already maujood hain</span>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Zone ID</th>
                        <th>Zone Name</th>
                        <th>Warehouse ID</th>
                        <th>Warehouse Name</th>
                        <th>Action / Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($preview as $row)
                        <tr>
                            <td>{{ $row['zone_id'] }}</td>
                            <td class="fw-semibold">{{ $row['zone_name'] }}</td>
                            <td>{{ $row['warehouse_id'] ?? '-' }}</td>
                            <td>{{ $row['warehouse_name'] }}</td>
                            <td>
                                @if ($row['status'] === 'CREATE')
                                    <span class="badge bg-success">WOULD CREATE</span>
                                @else
                                    <span class="badge bg-secondary">SKIP (Already exists)</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Koi zone nahi mila.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
