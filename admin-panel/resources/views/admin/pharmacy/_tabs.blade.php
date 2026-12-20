<ul class="nav nav-pills mb-3 gap-2">
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('admin.pharmacy.pharmacies') ? 'active' : '' }}" href="{{ route('admin.pharmacy.pharmacies') }}"><i class="fas fa-clinic-medical me-1"></i> Pharmacies</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('admin.pharmacy.prescriptions*') ? 'active' : '' }}" href="{{ route('admin.pharmacy.prescriptions') }}"><i class="fas fa-file-prescription me-1"></i> Prescriptions</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('admin.pharmacy.settings') ? 'active' : '' }}" href="{{ route('admin.pharmacy.settings') }}"><i class="fas fa-sliders-h me-1"></i> Settings</a></li>
</ul>
