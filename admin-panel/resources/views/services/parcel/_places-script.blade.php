<script>
(function() {
    let placesInitialized = false;
    const maps = {};
    const markers = {};

    const defaultLocation = { lat: 28.6139, lng: 77.2090 };

    const updateMap = (prefix, lat, lng) => {
        const numericLat = Number(lat);
        const numericLng = Number(lng);
        if (!Number.isFinite(numericLat) || !Number.isFinite(numericLng)) return;
        if (!maps[prefix]) return;

        const position = { lat: numericLat, lng: numericLng };
        maps[prefix].setCenter(position);
        maps[prefix].setZoom(15);
        markers[prefix].setPosition(position);
    };

    const fillAddress = (prefix, address, city, lat, lng) => {
        const addressField = document.getElementById(prefix + '_address');
        const cityField = document.getElementById(prefix + '_city');
        const latField = document.getElementById(prefix + '_lat');
        const lngField = document.getElementById(prefix + '_lng');
        const searchField = document.getElementById(prefix + '_search');

        if (addressField && address) addressField.value = address;
        if (cityField && city) cityField.value = city;
        if (latField && lat !== undefined) latField.value = lat;
        if (lngField && lng !== undefined) lngField.value = lng;
        if (searchField && address) searchField.value = address;
        updateMap(prefix, lat, lng);
    };

    const reverseFillAddress = (prefix, lat, lng) => {
        const fallback = 'Pinned location: https://www.google.com/maps?q=' + lat + ',' + lng;
        updateMap(prefix, lat, lng);

        if (!window.google?.maps?.Geocoder) {
            fillAddress(prefix, fallback, '', lat, lng);
            return;
        }

        const geocoder = new google.maps.Geocoder();
        geocoder.geocode({ location: { lat: Number(lat), lng: Number(lng) } }, (results, status) => {
            if (status === 'OK' && results?.[0]) {
                fillAddress(prefix, results[0].formatted_address, cityFromComponents(results[0].address_components), lat, lng);
                return;
            }

            fillAddress(prefix, fallback, '', lat, lng);
        });
    };

    window.fillSavedAddress = function(select, prefix) {
        const opt = select.options[select.selectedIndex];
        if (!opt || !opt.dataset.address) return;
        fillAddress(prefix, opt.dataset.address || '', opt.dataset.city || '', opt.dataset.lat || '', opt.dataset.lng || '');
    };

    const cityFromComponents = (components) => {
        const city = components?.find((component) =>
            component.types.includes('locality') ||
            component.types.includes('postal_town') ||
            component.types.includes('administrative_area_level_2')
        );

        return city?.long_name || '';
    };

    window.detectLocation = function(prefix) {
        if (!navigator.geolocation) {
            alert('Geolocation is not supported by this browser.');
            return;
        }

        navigator.geolocation.getCurrentPosition((pos) => {
            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;
            reverseFillAddress(prefix, lat, lng);
        }, () => {
            alert('Unable to detect location. Please search or enter the address.');
        });
    };

    const initParcelPlaces = () => {
        if (placesInitialized || !window.google?.maps?.places) {
            return Boolean(window.google?.maps?.places);
        }

        placesInitialized = true;

        document.querySelectorAll('[data-map-prefix]').forEach((node) => {
            const prefix = node.dataset.mapPrefix;
            if (!prefix || maps[prefix]) return;

            const latField = document.getElementById(prefix + '_lat');
            const lngField = document.getElementById(prefix + '_lng');
            const lat = Number(latField?.value) || defaultLocation.lat;
            const lng = Number(lngField?.value) || defaultLocation.lng;
            const center = { lat, lng };

            maps[prefix] = new google.maps.Map(node, {
                center,
                zoom: 14,
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: false,
            });
            markers[prefix] = new google.maps.Marker({
                map: maps[prefix],
                position: center,
                draggable: true,
            });

            maps[prefix].addListener('click', (event) => {
                const point = event.latLng;
                if (!point) return;
                reverseFillAddress(prefix, point.lat(), point.lng());
            });

            markers[prefix].addListener('dragend', (event) => {
                const point = event.latLng;
                if (!point) return;
                reverseFillAddress(prefix, point.lat(), point.lng());
            });
        });

        ['pickup', 'drop'].forEach((prefix) => {
            const input = document.getElementById(prefix + '_search');
            if (!input) return;

            const autocomplete = new google.maps.places.Autocomplete(input, {
                fields: ['formatted_address', 'geometry', 'address_components'],
                types: ['geocode']
            });

            autocomplete.addListener('place_changed', () => {
                const place = autocomplete.getPlace();
                if (!place?.geometry?.location) return;

                fillAddress(
                    prefix,
                    place.formatted_address || input.value,
                    cityFromComponents(place.address_components),
                    place.geometry.location.lat(),
                    place.geometry.location.lng()
                );
            });
        });

        return true;
    };

    window.initParcelPlaces = initParcelPlaces;

    document.addEventListener('DOMContentLoaded', function() {
        if (initParcelPlaces()) return;

        let attempts = 0;
        const timer = window.setInterval(() => {
            attempts += 1;
            if (initParcelPlaces() || attempts >= 40) {
                window.clearInterval(timer);
            }
        }, 250);
    });
})();
</script>
