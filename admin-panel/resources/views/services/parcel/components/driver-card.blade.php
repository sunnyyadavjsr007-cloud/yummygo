<div class="fm-parcel-card">
    <h2>{{ $title ?? 'Driver Assigned' }}</h2>
    <div class="fm-parcel-driver-card">
        <div class="fm-parcel-driver-card__avatar">{{ strtoupper(substr($driver->name ?? 'D', 0, 1)) }}</div>
        <div>
            <strong>{{ $driver->name ?? 'Delivery partner' }}</strong>
            <small>{{ $driver->phone ?? 'Contact available after assignment' }}</small>
        </div>
        <div class="fm-parcel-driver-card__rating">4.8</div>
    </div>
</div>
