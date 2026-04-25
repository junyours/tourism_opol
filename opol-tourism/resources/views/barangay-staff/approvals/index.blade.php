@extends('layouts.app')

@section('title', 'Approvals - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- Header --}}
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h2 class="fw-bold mb-0">Approvals</h2>
                <p class="text-muted mb-0">Review and approve submitted services and products</p>
            </div>
        </div>

        {{-- Alerts --}}
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- Stats --}}
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-warning bg-opacity-10 text-warning me-3">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $approvals->where('status', 'pending')->count() }}</h3>
                            <p class="text-muted mb-0 small">Pending</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-success bg-opacity-10 text-success me-3">
                            <i class="bi bi-check-circle"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $approvals->where('status', 'approved')->count() }}</h3>
                            <p class="text-muted mb-0 small">Approved</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-danger bg-opacity-10 text-danger me-3">
                            <i class="bi bi-x-circle"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $approvals->where('status', 'rejected')->count() }}</h3>
                            <p class="text-muted mb-0 small">Rejected</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Table --}}
        <div class="card">
            <div class="card-body pb-0">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <ul class="nav nav-tabs border-0">
                        <li class="nav-item">
                            <button class="nav-link active fw-semibold" id="pendingTab" onclick="switchApprovalTab('pending')">
                                <i class="bi bi-hourglass-split me-1"></i>Pending
                                <span class="badge bg-warning text-dark ms-1">{{ $approvals->where('status', 'pending')->count() }}</span>
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="approvedTab" onclick="switchApprovalTab('approved')">
                                <i class="bi bi-check-circle me-1"></i>Approved
                                <span class="badge bg-success ms-1">{{ $approvals->where('status', 'approved')->count() }}</span>
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="rejectedTab" onclick="switchApprovalTab('rejected')">
                                <i class="bi bi-x-circle me-1"></i>Rejected
                                <span class="badge bg-danger ms-1">{{ $approvals->where('status', 'rejected')->count() }}</span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            {{-- Pending --}}
            <div id="pendingSection">
                @php $pending = $approvals->where('status', 'pending'); @endphp
                @if($pending->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-hourglass display-1 mb-3"></i>
                        <p>No pending approvals.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Type</th>
                                    <th>Name</th>
                                    <th>Submitted By</th>
                                    <th>Submitted At</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($pending as $approval)
                                <tr>
                                    <td class="ps-4">
                                        <span class="badge bg-{{ $approval->entity_type === 'service' ? 'primary' : 'success' }}">
                                            {{ ucfirst($approval->entity_type) }}
                                        </span>
                                    </td>
                                    <td class="fw-semibold">{{ $approval->data['name'] ?? 'N/A' }}</td>
                                    <td>{{ $approval->submitter->full_name ?? 'N/A' }}</td>
                                    <td class="text-muted small">{{ $approval->submitted_at?->format('M d, Y h:i A') }}</td>
                                    <td class="text-end pe-4">
                                        {{-- View Details --}}
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                            onclick="viewDetails({{ json_encode($approval->data) }}, '{{ $approval->entity_type }}', '{{ $approval->submitter->full_name ?? 'N/A' }}', '{{ $approval->submitted_at?->format('M d, Y h:i A') }}', '{{ $approval->id }}')">
                                            <i class="bi bi-eye"></i> View
                                        </button>

                                        {{-- Approve --}}
                                        <form method="POST" action="{{ route('barangay.approvals.approve', $approval->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success"
                                                onclick="return confirm('Approve this submission?')">
                                                <i class="bi bi-check-lg"></i> Approve
                                            </button>
                                        </form>

                                        {{-- Reject --}}
                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal"
                                            data-bs-target="#rejectModal"
                                            data-id="{{ $approval->id }}">
                                            <i class="bi bi-x-lg"></i> Reject
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Approved --}}
            <div id="approvedSection" style="display:none;">
                @php $approved = $approvals->where('status', 'approved'); @endphp
                @if($approved->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-check-circle display-1 mb-3"></i>
                        <p>No approved submissions yet.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Type</th>
                                    <th>Name</th>
                                    <th>Submitted By</th>
                                    <th>Reviewed By</th>
                                    <th>Reviewed At</th>
                                    <th class="text-end pe-4">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($approved as $approval)
                                <tr>
                                    <td class="ps-4">
                                        <span class="badge bg-{{ $approval->entity_type === 'service' ? 'primary' : 'success' }}">
                                            {{ ucfirst($approval->entity_type) }}
                                        </span>
                                    </td>
                                    <td class="fw-semibold">{{ $approval->data['name'] ?? 'N/A' }}</td>
                                    <td>{{ $approval->submitter->full_name ?? 'N/A' }}</td>
                                    <td>{{ $approval->reviewer->full_name ?? 'N/A' }}</td>
                                    <td class="text-muted small">{{ $approval->reviewed_at?->format('M d, Y h:i A') }}</td>
                                    <td class="text-end pe-4">
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                            onclick="viewDetails({{ json_encode($approval->data) }}, '{{ $approval->entity_type }}', '{{ $approval->submitter->full_name ?? 'N/A' }}', '{{ $approval->submitted_at?->format('M d, Y h:i A') }}', null)">
                                            <i class="bi bi-eye"></i> View
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Rejected --}}
            <div id="rejectedSection" style="display:none;">
                @php $rejected = $approvals->where('status', 'rejected'); @endphp
                @if($rejected->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-x-circle display-1 mb-3"></i>
                        <p>No rejected submissions.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Type</th>
                                    <th>Name</th>
                                    <th>Submitted By</th>
                                    <th>Reviewed By</th>
                                    <th>Rejection Reason</th>
                                    <th>Rejected At</th>
                                    <th class="text-end pe-4">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rejected as $approval)
                                <tr>
                                    <td class="ps-4">
                                        <span class="badge bg-{{ $approval->entity_type === 'service' ? 'primary' : 'success' }}">
                                            {{ ucfirst($approval->entity_type) }}
                                        </span>
                                    </td>
                                    <td class="fw-semibold">{{ $approval->data['name'] ?? 'N/A' }}</td>
                                    <td>{{ $approval->submitter->full_name ?? 'N/A' }}</td>
                                    <td>{{ $approval->reviewer->full_name ?? 'N/A' }}</td>
                                    <td class="text-muted small">{{ $approval->rejection_reason ?? '—' }}</td>
                                    <td class="text-muted small">{{ $approval->reviewed_at?->format('M d, Y h:i A') }}</td>
                                    <td class="text-end pe-4">
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                            onclick="viewDetails({{ json_encode($approval->data) }}, '{{ $approval->entity_type }}', '{{ $approval->submitter->full_name ?? 'N/A' }}', '{{ $approval->submitted_at?->format('M d, Y h:i A') }}', null)">
                                            <i class="bi bi-eye"></i> View
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- View Details Modal --}}
<div class="modal fade" id="detailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-eye me-2 text-primary"></i>
                    <span id="detailsModalTitle">Submission Details</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                {{-- Submitter Info --}}
                <div class="alert alert-light border mb-4">
                    <div class="row">
                        <div class="col-sm-6">
                            <small class="text-muted fw-semibold text-uppercase">Submitted By</small>
                            <p class="mb-0 fw-semibold" id="detailSubmitter"></p>
                        </div>
                        <div class="col-sm-6">
                            <small class="text-muted fw-semibold text-uppercase">Submitted At</small>
                            <p class="mb-0" id="detailSubmittedAt"></p>
                        </div>
                    </div>
                </div>

                {{-- Image --}}
                <div id="detailImageWrap" class="mb-4 d-none">
                    <img id="detailImage" src="" class="img-fluid rounded" style="max-height:240px;object-fit:cover;width:100%;" alt="Product/Service Image">
                </div>

                {{-- Details Grid --}}
                <div class="row g-3" id="detailsGrid"></div>

                {{-- Description --}}
                <div id="detailDescriptionWrap" class="mt-3 d-none">
                    <small class="text-muted fw-semibold text-uppercase">Description</small>
                    <p class="mt-1" id="detailDescription"></p>
                </div>

                {{-- Location --}}
                <div id="detailLocationWrap" class="mt-3 d-none">
                    <small class="text-muted fw-semibold text-uppercase">Location</small>
                    <p class="mt-1" id="detailLocation"></p>
                </div>

                {{-- Contact --}}
                <div id="detailContactWrap" class="mt-3 d-none">
                    <small class="text-muted fw-semibold text-uppercase">Contact</small>
                    <div class="mt-1" id="detailContact"></div>
                </div>
            </div>
            <div class="modal-footer" id="detailsModalFooter">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Reject Modal --}}
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-x-circle me-2 text-danger"></i>Reject Submission</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="rejectForm">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Reason for Rejection</label>
                        <textarea name="rejection_reason" class="form-control" rows="3"
                            placeholder="Enter reason for rejection (optional)"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger"><i class="bi bi-x-lg me-1"></i>Reject</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function switchApprovalTab(tab) {
    ['pending', 'approved', 'rejected'].forEach(t => {
        document.getElementById(t + 'Section').style.display = t === tab ? 'block' : 'none';
        document.getElementById(t + 'Tab').classList.toggle('active', t === tab);
        document.getElementById(t + 'Tab').classList.toggle('fw-semibold', t === tab);
    });
}

function viewDetails(data, type, submitter, submittedAt, approvalId) {
    // Title
    document.getElementById('detailsModalTitle').textContent =
        (type === 'service' ? 'Service' : 'Product') + ' Details: ' + (data.name ?? '');

    // Submitter
    document.getElementById('detailSubmitter').textContent  = submitter;
    document.getElementById('detailSubmittedAt').textContent = submittedAt;

    // Image
    if (data.image_url) {
        document.getElementById('detailImage').src = data.image_url;
        document.getElementById('detailImageWrap').classList.remove('d-none');
    } else {
        document.getElementById('detailImageWrap').classList.add('d-none');
    }

    // Details Grid
    let gridHtml = '';
    if (type === 'product') {
        gridHtml += detailCol('Name',     data.name     ?? '—');
        gridHtml += detailCol('Price',    data.price ? '₱' + parseFloat(data.price).toLocaleString() : '—');
        gridHtml += detailCol('Unit',     data.unit     ?? '—');
        gridHtml += detailCol('Stock',    data.stock_quantity ?? '—');
        gridHtml += detailCol('Barangay', data.barangay ?? '—');
        gridHtml += detailCol('Category', data.category_id ?? '—');
        gridHtml += detailCol('Status',   data.status   ?? '—');
    } else {
        gridHtml += detailCol('Name',        data.name        ?? '—');
        gridHtml += detailCol('Min Price',   data.price_min ? '₱' + parseFloat(data.price_min).toLocaleString() : '—');
        gridHtml += detailCol('Max Price',   data.price_max ? '₱' + parseFloat(data.price_max).toLocaleString() : '—');
        gridHtml += detailCol('Unit',        data.unit        ?? '—');
        gridHtml += detailCol('Barangay',    data.barangay    ?? '—');
        gridHtml += detailCol('Provider',    data.provider_name ?? '—');
        gridHtml += detailCol('Address',     data.address     ?? '—');
        gridHtml += detailCol('Status',      data.status      ?? '—');
    }
    document.getElementById('detailsGrid').innerHTML = gridHtml;

    // Description
    if (data.description) {
        document.getElementById('detailDescription').textContent = data.description;
        document.getElementById('detailDescriptionWrap').classList.remove('d-none');
    } else {
        document.getElementById('detailDescriptionWrap').classList.add('d-none');
    }

    // Location
    if (data.latitude || data.longitude || data.location) {
        let loc = '';
        if (data.location) loc += data.location + '<br>';
        if (data.latitude && data.longitude) loc += `Lat: ${data.latitude}, Lng: ${data.longitude}`;
        document.getElementById('detailLocation').innerHTML = loc;
        document.getElementById('detailLocationWrap').classList.remove('d-none');
    } else {
        document.getElementById('detailLocationWrap').classList.add('d-none');
    }

    // Contact
    if (data.contact_person || data.contact_phone || data.contact_email) {
        let contact = '';
        if (data.contact_person) contact += `<div><i class="bi bi-person me-1"></i>${data.contact_person}</div>`;
        if (data.contact_phone)  contact += `<div><i class="bi bi-telephone me-1"></i>${data.contact_phone}</div>`;
        if (data.contact_email)  contact += `<div><i class="bi bi-envelope me-1"></i>${data.contact_email}</div>`;
        document.getElementById('detailContact').innerHTML = contact;
        document.getElementById('detailContactWrap').classList.remove('d-none');
    } else {
        document.getElementById('detailContactWrap').classList.add('d-none');
    }

    // Footer actions — only show approve/reject for pending
    const footer = document.getElementById('detailsModalFooter');
    if (approvalId) {
        footer.innerHTML = `
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            <form method="POST" action="/barangay/approvals/${approvalId}/approve" class="d-inline">
                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                <button type="submit" class="btn btn-success" onclick="return confirm('Approve this submission?')">
                    <i class="bi bi-check-lg me-1"></i>Approve
                </button>
            </form>
            <button type="button" class="btn btn-danger" data-bs-dismiss="modal"
                onclick="setTimeout(() => { document.querySelector('[data-id=\\'${approvalId}\\']').click() }, 300)">
                <i class="bi bi-x-lg me-1"></i>Reject
            </button>
        `;
    } else {
        footer.innerHTML = `<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>`;
    }

    new bootstrap.Modal(document.getElementById('detailsModal')).show();
}

function detailCol(label, value) {
    return `
        <div class="col-sm-6 col-md-4">
            <div class="border rounded p-2">
                <small class="text-muted fw-semibold text-uppercase d-block" style="font-size:10px;">${label}</small>
                <span class="fw-semibold">${value}</span>
            </div>
        </div>
    `;
}

document.getElementById('rejectModal').addEventListener('show.bs.modal', function(event) {
    const id = event.relatedTarget.getAttribute('data-id');
    document.getElementById('rejectForm').action = `/barangay/approvals/${id}/reject`;
});
</script>
@endsection