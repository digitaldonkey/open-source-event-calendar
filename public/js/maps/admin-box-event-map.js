/**
 * @file Leaflet maps Admin
 */
wp.domReady(function() {
    runIfElementIsVisible('osec-map').then((map_div) => {
        new GeocoderMap(map_div, osec_leaflet_admin);
    })
})
class GeocoderMap {
    constructor(map_div, options) {
        this.options = options;

        map_div.style.height = this.options.map_height;

        // Interactive Form Elements
        this.lat_input = document.getElementById("osec_latitude");
        this.long_input = document.getElementById("osec_longitude");


        this.map = L.map('osec-map');
        this. marker = L.marker([this.lat_input.value, this.long_input.value]).addTo(this.map);

        const geocoderOptions = {
            geocodingQueryParams: this.options.geocodingQueryParams,
            htmlTemplate: this.suggestionsTemplate,
        };
        if (this.options.geocoder_service_url) {
            geocoderOptions.serviceUrl = this.options.geocoder_service_url;
        }
        const geocoder = L.Control.Geocoder.nominatim(geocoderOptions);
        // Search while typing only when enabled (setting "Search addresses while typing"), as Nominatim's
        // usage policy forbids it. Otherwise no suggest at all: the control then searches on Enter only.
        geocoder.suggest = Number(this.options.search_as_you_type) === 1 ? geocoder.geocode : null;

        // Add Search form to map.
        new L.Control.Geocoder({
            collapsed: false, // Wide Search input
            placeholder: osec_leaflet_admin.placeholder,
            iconLabel: osec_leaflet_admin.placeholder,
            showUniqueResult: false,
            defaultMarkGeocode: false,
            // Minimum number characters before suggest functionality is used (if available from geocoder)
            suggestMinLength: 3,
            // Milliseconds after typing stopped before searching while typing (filter osec_maps_backend_options_alter).
            suggestTimeout: this.suggestTimeout(),
            geocoder
        })
        .on('markgeocode', this.onMarkGeoCode).addTo(this.map);


        // Init map.
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: this.options.map_max_zooom,
            attribution: '&copy; <a href="http://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(this.map);

        // In case of manual change of coordinates.
        this.lat_input.addEventListener("change", this.renderMap);
        this.long_input.addEventListener("change", this.renderMap);
        this.initToggleChordsVisibility();
        this.renderMap();
    }

    renderMap = () => {
        this.ensureDottedCoordinates();
        this.map.setView([
            this.lat_input.value,
            this.long_input.value,
        ], this.options.map_zoom );
        this.marker.setLatLng([this.lat_input.value, this.long_input.value]).update();
    }

    ensureDottedCoordinates() {
        for (let item of document.getElementsByClassName('osec-js-ensure-dotted')) {
            if (item.value.includes(',')) {
                item.value = item.value.replace(',', '.');
            }
        }
    }
    initToggleChordsVisibility() {
        const checkbox = document.getElementById('osec_input_coordinates');
        let timoutId = undefined;
        checkbox.addEventListener("change", (event) => {
            const table = document.getElementById('osec_table_coordinates');
            const long = document.getElementById('osec_longitude');
            const lat = document.getElementById('osec_latitude');

            if (event.target.checked) {
                if (typeof timoutId === "number") {
                    clearTimeout(timoutId)
                }
                table.classList.remove('is-hidden');
                long.setAttribute('type', 'text');
                lat.setAttribute('type', 'text');
            }
            else {
                table.classList.add('is-hidden');
                timoutId = setTimeout(() => {
                    long.setAttribute('type', 'hidden');
                    lat.setAttribute('type', 'hidden');
                }, 1000);
            }
        });
    }
    onMarkGeoCode = (event) => {
        // Update Search form
        const display_name = this.formatAddress(event.geocode)
        event.sourceTarget._input.value = display_name;
        // Results update WP
        event.geocode.properties.display_name = display_name;

        this.lat_input.value = event.geocode.properties.lat;
        this.long_input.value = event.geocode.properties.lon;


        this.updateWpForm(event.geocode.properties)
        this.renderMap()
    }

    formatAddress = (geocode) => {
        const template = this.options.geocode_to_address_template;
        // Experimental.
        // @see OSEC_GEOCODE_TO_ADDRESS_TEMPLATE
        if (!template || template.length === 0) {
            return geocode.display_name
        }

        const address = geocode.properties.address;
        let value = '';

        template.split(',').forEach(function(part) {
            const current = part.trim();

            // Alternatives:
            //   OR selector; First hit.
            if (current.includes('|')) {
                current.split('|').every(function(alternative) {
                    // Get the first available alternative only.
                    if (Object.hasOwn(address, alternative)) {
                        value = value.concat(address[alternative] + ' ');
                        return false;
                    }
                    return true;
                });
            }
            else if (address[current]) {
                value = value.concat(address[current] + ' ');
            }
            if (current === 'separator') {
                value = value.trim() + ', '
            }
        });
        // Drop the empty parts between separators (no street, no district...).
        return value.split(',').map((part) => part.trim()).filter(Boolean).join(', ');
    }

    updateWpForm (geocode){
        function updateElement(id, value) {
            const elm = document.getElementById(id);
            elm.value = value ?? '';
        }

        const venue = document.getElementById('osec_venue');
        if (!venue.value && geocode.name) {
            venue.value = geocode.name;
        }
        updateElement('osec_address', geocode.display_name);
        const address = geocode.address;
        // Smaller places have no "city"; borough/suburb are parts of a city, not its province.
        updateElement('osec_city', address.city ?? address.town ?? address.village ?? address.hamlet ?? address.municipality);
        updateElement('osec_province', address.state ?? address.province ?? address.region);
        updateElement('osec_postal_code', geocode.address.postcode);
        updateElement('osec_country', geocode.address.country);
        updateElement('osec_country_short', geocode.address.country_code);
    }

    /**
     * Nominatim address keys that name the street, in order of preference.
     * Many places have no "road" but a square, pedestrian zone or path (e.g. "Pariser Platz").
     * Keep in sync with the default of OSEC_GEOCODE_TO_ADDRESS_TEMPLATE.
     */
    static STREET_KEYS = ['road', 'square', 'pedestrian', 'footway', 'path'];

    /**
     * Nominatim address keys that name the place, largest first (as the city field of the event form).
     * Keep in sync with the default of OSEC_GEOCODE_TO_ADDRESS_TEMPLATE.
     */
    static PLACE_KEYS = ['city', 'town', 'village', 'hamlet', 'municipality'];

    /**
     * The first of the given keys the address has a value for.
     *
     * @param {Object} address Nominatim address object.
     * @param {string[]} keys Keys in order of preference.
     * @return {string|undefined} The value.
     */
    static firstOf = (address, keys) => keys.map((key) => address[key]).find(Boolean);

    /**
     * Pause after the last keystroke before searching while typing.
     *
     * @return {number} Milliseconds from the suggest_timeout option; 1000 if missing or invalid.
     */
    suggestTimeout = () => {
        const value = this.options.suggest_timeout;
        const timeout = value === null || value === undefined || String(value).trim() === '' ? NaN : Number(value);
        return Number.isFinite(timeout) && timeout >= 0 ? timeout : 1000;
    }

    // Search Results template
    suggestionsTemplate = (NominatimResult) => {
        const address = NominatimResult.address;
        const street = GeocoderMap.firstOf(address, GeocoderMap.STREET_KEYS);
        const place = GeocoderMap.firstOf(address, GeocoderMap.PLACE_KEYS);
        let className;
        const parts = [];
        if (street || address.building) {
            parts.push('{building} {osec_street} {house_number}');
        }

        if (place) {
            className = parts.length > 0 ? 'leaflet-control-geocoder-address-detail' : '';
            parts.push(
                '<span class="'  + className + '">{postcode} {osec_place}</span>'
            );
        }

        if (address.state || address.country) {
            className = parts.length > 0 ? 'leaflet-control-geocoder-address-context' : '';
            parts.push('<span class="' + className + '">{state} {country}</span>');
        }

        return this.templateRender(parts.join(' '), {...address, osec_street: street, osec_place: place});
    }

    /**
     * Fills {placeholders} in an HTML template with HTML-escaped values.
     *
     * The values come from the geocoding service (OpenStreetMap data, editable by anyone), and the
     * geocoder inserts the result with innerHTML, so every value is escaped like the library's own template.
     *
     * @param {string} str  HTML template with {key} placeholders.
     * @param {Object} data Values by key; functions are called with data.
     * @return {string} HTML.
     */
    templateRender = (str, data) => {
        const entities = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#x27;', '`': '&#x60;'};
        return str.replace(/\{ *([\w_]+) *\}/g, (str, key) => {
            let value = data[key];
            if (value === undefined || value === null) {
                value = '';
            } else if (typeof value === 'function') {
                value = value(data);
            }
            return String(value).replace(/[&<>"'`]/g, (char) => entities[char]);
        });
    }
}
