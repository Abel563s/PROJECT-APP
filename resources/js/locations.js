import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';
import '../css/locations.css';

const page = document.getElementById('locationsPage');
if (page) {
    const config = JSON.parse(document.getElementById('locationsConfig').textContent);
    const defaultCenter = [9.03, 38.74];
    const osmAttribution = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>';
    const map = L.map('projectMap', { scrollWheelZoom: true }).setView(defaultCenter, 5);
    const layers = {
        osm: L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: osmAttribution,
        }),
        voyager: L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
            maxZoom: 19,
            attribution: `${osmAttribution} | &copy; <a href="https://carto.com/attributions">CARTO</a>`,
        }),
    };
    let activeLayer = layers.osm;
    activeLayer.addTo(map);

    const markers = L.markerClusterGroup({
        maxClusterRadius: 55,
        showCoverageOnHover: false,
        spiderfyOnMaxZoom: true,
        iconCreateFunction: (cluster) => L.divIcon({
            html: `<div class="location-cluster">${cluster.getChildCount()}</div>`,
            className: 'location-cluster-shell',
            iconSize: [42, 42],
        }),
    }).addTo(map);

    const mapContainer = document.getElementById('projectMap');
    const mapEmptyState = document.getElementById('mapEmptyState');
    const mapView = document.getElementById('mapView');
    const listView = document.getElementById('listView');
    const rows = document.getElementById('locationProjectRows');
    const searchInput = document.getElementById('locationSearch');
    const filterElements = [
        document.getElementById('locationBusinessUnit'),
        document.getElementById('locationSector'),
        document.getElementById('locationStatus'),
        document.getElementById('locationType'),
        document.getElementById('locationAssignmentStatus'),
    ];
    let projects = [];
    let projectsToRegister = [];
    let markerByProject = new Map();
    let dataRequest;
    let searchTimer;
    let modalMap;
    let assignmentMarker;
    let modalProject;
    let lastGeocodeAt = 0;
    let toastTimer;

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[character]);

    const formatNumber = (value) => new Intl.NumberFormat().format(Number(value || 0));
    const markerColor = (status) => {
        switch (String(status || '').trim().toLowerCase()) {
            case 'completed':
                return '#22c55e';
            case 'in progress':
                return '#eab308';
            case 'suspended':
                return '#f43f5e';
            default:
                return '#00adc5';
        }
    };
    const projectUrl = (id) => config.projectUrl.replace('__PROJECT_ID__', encodeURIComponent(id));
    const projectIndexUrl = (project) => {
        const url = new URL(config.projectIndexUrl, window.location.origin);
        url.searchParams.set('view_project', project.id);
        url.searchParams.set('view_project_status', project.status || '');
        return url.toString();
    };
    const projectLocationUrl = (template, id) => template.replace('__PROJECT_ID__', encodeURIComponent(id));

    function showToast(message, isError = false) {
        const toast = document.getElementById('locationToast');
        toast.textContent = message;
        toast.className = `pointer-events-none fixed bottom-5 right-5 z-[120] max-w-sm rounded-xl border px-4 py-3 text-xs font-bold shadow-xl ${
            isError
                ? 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200'
                : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
        }`;
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => toast.classList.add('hidden'), 4200);
    }

    function currentFilters() {
        const params = new URLSearchParams();
        const search = searchInput.value.trim();
        if (search) params.set('search', search);
        if (document.getElementById('locationBusinessUnit').value) params.set('business_unit_id', document.getElementById('locationBusinessUnit').value);
        if (document.getElementById('locationSector').value) params.set('sector_id', document.getElementById('locationSector').value);
        if (document.getElementById('locationStatus').value) params.set('status', document.getElementById('locationStatus').value);
        if (document.getElementById('locationType').value) params.set('project_type', document.getElementById('locationType').value);
        if (document.getElementById('locationAssignmentStatus').value) params.set('location_status', document.getElementById('locationAssignmentStatus').value);
        return params;
    }

    function markerIcon(status) {
        return L.divIcon({
            className: 'project-marker-icon',
            html: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="26" height="30" aria-hidden="true" style="display:block;filter:drop-shadow(0 2px 3px rgba(15,23,42,.4))"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z" fill="${markerColor(status)}" stroke="#fff" stroke-width="1.5" stroke-linejoin="round"/><circle cx="12" cy="10" r="2.5" fill="#fff"/></svg>`,
            iconSize: [26, 30],
            iconAnchor: [13, 28],
            popupAnchor: [0, -26],
        });
    }

    function popupContent(project) {
        const location = project.location;
        const manager = project.manager || (project.coordinators || []).join(', ') || 'Not assigned';
        const budget = project.budget === undefined ? '' : `<div class="mt-2 flex justify-between gap-3 border-t border-slate-100 pt-2 text-[10px] dark:border-slate-700"><span class="text-slate-500">Project Budget</span><strong class="text-slate-800 dark:text-slate-100">${escapeHtml(formatNumber(project.budget))}</strong></div>`;
        return `
            <div class="min-w-[220px]">
                <p class="text-[9px] font-black uppercase tracking-wider text-[#00ADC5]">${escapeHtml(project.project_code || project.custom_id || 'Project')}</p>
                <h3 class="mt-1 text-[13px] font-black leading-snug text-slate-900 dark:text-slate-100">${escapeHtml(project.project_name)}</h3>
                <div class="mt-2 space-y-1 text-[10px] text-slate-600 dark:text-slate-300">
                    <p><span class="font-bold">Category:</span> ${escapeHtml(project.project_type || 'Not set')}</p>
                    <p><span class="font-bold">Status:</span> ${escapeHtml(project.status || 'Not set')}</p>
                    <p><span class="font-bold">Business Unit:</span> ${escapeHtml(project.business_unit || 'Not assigned')}</p>
                    <p><span class="font-bold">Sector:</span> ${escapeHtml(project.sector || 'Not assigned')}</p>
                    <p><span class="font-bold">Location:</span> ${escapeHtml([location.specific_location, location.city, location.region, location.country].filter(Boolean).join(', '))}</p>
                    <p><span class="font-bold">Manager / Coordinator:</span> ${escapeHtml(manager)}</p>
                </div>
                ${budget}
                <a href="${escapeHtml(projectIndexUrl(project))}" class="location-project-view-link mt-3 inline-flex w-full items-center justify-center rounded-lg bg-[#00515F] px-3 py-2 text-[10px] font-black text-white transition hover:bg-[#006c7c]">View Project</a>
            </div>`;
    }

    function setStatistics(statistics) {
        document.getElementById('kpiTotal').textContent = formatNumber(statistics.total);
        document.getElementById('kpiMapped').textContent = formatNumber(statistics.mapped);
        document.getElementById('kpiUnassigned').textContent = formatNumber(statistics.unassigned);
        document.getElementById('kpiCoverage').textContent = formatNumber(statistics.coverage);
        document.getElementById('resultCount').textContent = formatNumber(statistics.total);
    }

    function renderDistribution(elementId, values) {
        const container = document.getElementById(elementId);
        if (!values.length) {
            container.innerHTML = '<p class="py-2 text-[10px] font-medium text-slate-400">No location data available.</p>';
            return;
        }

        const maximum = Math.max(...values.map((entry) => entry.count), 1);
        container.innerHTML = values.map((entry) => `
            <div>
                <div class="mb-1 flex items-center justify-between gap-2 text-[10px]">
                    <span class="truncate font-bold text-slate-700 dark:text-slate-200" title="${escapeHtml(entry.name)}">${escapeHtml(entry.name)}</span>
                    <span class="shrink-0 font-black text-slate-500 dark:text-slate-400">${formatNumber(entry.count)}</span>
                </div>
                <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><span class="block h-full rounded-full bg-gradient-to-r from-[#00515F] to-[#00ADC5]" style="width:${Math.max(4, (entry.count / maximum) * 100)}%"></span></div>
            </div>`).join('');
    }

    function renderFocusOptions() {
        const select = document.getElementById('focusProject');
        const current = select.value;
        select.innerHTML = '<option value="">Select a project to locate…</option>';
        projects.forEach((project) => {
            const option = document.createElement('option');
            option.value = project.id;
            option.textContent = `${project.project_code || project.custom_id} · ${project.project_name}${project.location ? '' : ' (no location)'}`;
            select.append(option);
        });
        if (projects.some((project) => String(project.id) === current)) select.value = current;
    }

    function renderRows() {
        document.getElementById('listEmptyState').classList.toggle('hidden', projects.length > 0);
        if (!projects.length) {
            rows.innerHTML = '';
            return;
        }
        rows.innerHTML = projects.map((project) => {
            const location = project.location;
            const locationLabel = location
                ? escapeHtml([location.specific_location, location.city, location.region, location.country].filter(Boolean).join(', '))
                : `<span class="font-bold text-amber-700 dark:text-amber-300">Awaiting map pin</span>${project.legacy_location ? `<span class="mt-0.5 block truncate text-[9px] font-medium text-slate-400">Existing: ${escapeHtml(project.legacy_location)}</span>` : ''}`;
            const coordinates = location
                ? `${Number(location.latitude).toFixed(5)}, ${Number(location.longitude).toFixed(5)}`
                : '—';
            const action = project.can_manage_location
                ? `<button type="button" class="location-row-action" data-action="manage" data-project-id="${escapeHtml(project.id)}">${location ? 'Edit Location' : 'Assign Location'}</button>`
                : location
                    ? `<button type="button" class="location-row-action" data-action="focus" data-project-id="${escapeHtml(project.id)}">View on Map</button>`
                    : '<span class="text-[10px] font-semibold text-slate-400">No location</span>';

            return `<tr class="transition hover:bg-cyan-50/40 dark:hover:bg-slate-800/60">
                <td class="whitespace-nowrap px-4 py-3 text-[10px] font-black text-[#00515F] dark:text-cyan-300">${escapeHtml(project.project_code || project.custom_id || '—')}</td>
                <td class="max-w-[230px] px-4 py-3"><a class="block truncate text-[11px] font-black text-slate-800 hover:text-[#00ADC5] dark:text-slate-100" title="${escapeHtml(project.project_name)}" href="${escapeHtml(projectUrl(project.id))}">${escapeHtml(project.project_name)}</a><span class="mt-0.5 block text-[9px] text-slate-400">${escapeHtml(project.project_type || 'Category not set')}</span></td>
                <td class="px-4 py-3 text-[10px] font-semibold text-slate-600 dark:text-slate-300">${escapeHtml(project.business_unit || '—')}</td>
                <td class="px-4 py-3 text-[10px] font-semibold text-slate-600 dark:text-slate-300">${escapeHtml(project.sector || '—')}</td>
                <td class="whitespace-nowrap px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-1 text-[9px] font-black text-slate-600 dark:bg-slate-800 dark:text-slate-300">${escapeHtml(project.status || '—')}</span></td>
                <td class="max-w-[220px] px-4 py-3 text-[10px] font-semibold text-slate-600 dark:text-slate-300"><span class="block truncate" title="${location ? locationLabel : 'Awaiting assignment'}">${locationLabel}</span></td>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-[9px] font-bold text-slate-500 dark:text-slate-400">${escapeHtml(coordinates)}</td>
                <td class="whitespace-nowrap px-4 py-3 text-right">${action}</td>
            </tr>`;
        }).join('');
    }

    function fitVisibleMarkers() {
        const locations = projects.filter((project) => project.location).map((project) => [
            Number(project.location.latitude),
            Number(project.location.longitude),
        ]);
        if (!locations.length) {
            map.setView(defaultCenter, 5);
        } else if (locations.length === 1) {
            map.setView(locations[0], 12);
        } else {
            map.fitBounds(L.latLngBounds(locations), { padding: [40, 40], maxZoom: 13 });
        }
    }

    function renderMarkers() {
        markers.clearLayers();
        markerByProject = new Map();
        const visibleProjects = projects.filter((project) => project.location);

        visibleProjects.forEach((project) => {
            const position = [Number(project.location.latitude), Number(project.location.longitude)];
            const marker = L.marker(position, { icon: markerIcon(project.status) });
            marker.bindPopup(popupContent(project), { maxWidth: 310, minWidth: 235 });
            markers.addLayer(marker);
            markerByProject.set(String(project.id), marker);
        });

        mapEmptyState.classList.toggle('hidden', visibleProjects.length > 0);
        mapEmptyState.classList.toggle('flex', visibleProjects.length === 0);
        fitVisibleMarkers();
    }

    async function loadProjects({ initial = false } = {}) {
        if (dataRequest) dataRequest.abort();
        dataRequest = new AbortController();
        const loading = document.getElementById('locationLoading');
        const errorBox = document.getElementById('locationLoadError');
        if (initial) loading.classList.remove('hidden');
        errorBox.classList.add('hidden');
        try {
            const url = new URL(config.dataUrl, window.location.origin);
            currentFilters().forEach((value, key) => url.searchParams.set(key, value));
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: dataRequest.signal,
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Unable to load project locations.');

            projects = data.projects || [];
            setStatistics(data.statistics || { total: 0, mapped: 0, unassigned: 0, coverage: 0 });
            renderDistribution('regionDistribution', data.regions || []);
            renderDistribution('cityDistribution', data.cities || []);
            renderDistribution('businessUnitDistribution', data.businessUnits || []);
            renderFocusOptions();
            renderRows();
            renderMarkers();
            document.getElementById('locationWorkspace').classList.remove('hidden');
            window.requestAnimationFrame(() => {
                map.invalidateSize({ pan: false });
                fitVisibleMarkers();
            });
        } catch (error) {
            if (error.name === 'AbortError') return;
            errorBox.textContent = error.message || 'Unable to load project locations. Please try again.';
            errorBox.classList.remove('hidden');
        } finally {
            if (initial) loading.classList.add('hidden');
        }
    }

    function focusProject(id) {
        const project = projects.find((entry) => String(entry.id) === String(id));
        const marker = markerByProject.get(String(id));
        if (!project) return;
        if (!project.location || !marker) {
            showToast('This project does not have a location assigned yet.', true);
            return;
        }
        document.getElementById('showMapView').click();
        window.setTimeout(() => {
            map.invalidateSize();
            markers.zoomToShowLayer(marker, () => {
                marker.openPopup();
                map.setView(marker.getLatLng(), Math.max(map.getZoom(), 12));
            });
        }, 80);
    }

    function switchView(showMap) {
        mapView.classList.toggle('hidden', !showMap);
        listView.classList.toggle('hidden', showMap);
        document.getElementById('showMapView').classList.toggle('is-active', showMap);
        document.getElementById('showListView').classList.toggle('is-active', !showMap);
        document.getElementById('workspaceTitle').textContent = showMap ? 'Geographical project map' : 'Registered project locations';
        if (showMap) window.setTimeout(() => map.invalidateSize(), 80);
    }

    function syncSectorOptions() {
        const unitId = document.getElementById('locationBusinessUnit').value;
        const select = document.getElementById('locationSector');
        Array.from(select.options).forEach((option) => {
            if (!option.value) return;
            option.hidden = Boolean(unitId && option.dataset.businessUnit !== unitId);
        });
        if (select.selectedOptions[0]?.hidden) select.value = '';
    }

    function fillModalProject(project, showProjectSelector = false) {
        modalProject = project;
        const form = document.getElementById('locationForm');
        form.reset();
        document.getElementById('locationProjectId').value = project.id;
        const projectSelect = document.getElementById('registerProjectSelect');
        if (projectSelect) projectSelect.value = String(project.id);
        document.getElementById('locationProjectSelector').classList.toggle('hidden', !showProjectSelector);
        document.getElementById('locationDetails').classList.remove('hidden');
        document.getElementById('saveLocationButton').classList.remove('hidden');
        document.getElementById('modalProjectName').textContent = project.project_name;
        document.getElementById('modalProjectCode').textContent = `${project.project_code || project.custom_id || '—'} · ${project.custom_id || ''}`;
        document.getElementById('modalProjectMeta').textContent = `${project.business_unit || 'No business unit'} · ${project.status || 'No status'}`;
        document.getElementById('locationModalTitle').textContent = 'Manage Project Location';
        document.getElementById('projectSelectionMessage').textContent = showProjectSelector
            ? project.location
                ? 'Update the existing location for this project.'
                : 'A location will be registered for this project.'
            : 'Choose an existing project to add its location.';
        document.getElementById('removeLocationButton').classList.toggle('hidden', !project.location);
        document.getElementById('locationFormErrors').classList.add('hidden');
        document.getElementById('geocodeMessage').classList.add('hidden');
        document.getElementById('geocodeResults').classList.add('hidden');
        if (assignmentMarker) {
            modalMap?.removeLayer(assignmentMarker);
            assignmentMarker = null;
        }

        if (project.location) {
            Object.entries(project.location).forEach(([key, value]) => {
                const field = form.elements.namedItem(key);
                if (field && value !== null && value !== undefined) field.value = value;
            });
            document.getElementById('locationAudit').innerHTML = `
                <p>Assigned by <strong class="text-slate-700 dark:text-slate-200">${escapeHtml(project.location.created_by || 'Unknown')}</strong> · ${escapeHtml(project.location.created_at || 'Date unavailable')}</p>
                <p>Last updated by <strong class="text-slate-700 dark:text-slate-200">${escapeHtml(project.location.updated_by || project.location.created_by || 'Unknown')}</strong> · ${escapeHtml(project.location.updated_at || project.location.created_at || 'Date unavailable')}</p>`;
            document.getElementById('locationAudit').classList.remove('hidden');
        } else {
            document.getElementById('locationAudit').classList.add('hidden');
            form.elements.namedItem('full_address').value = project.legacy_location || '';
        }

        const modal = document.getElementById('locationModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
        document.getElementById('assignmentMapError').classList.add('hidden');
        if (!modalMap) initializeAssignmentMap();
        window.setTimeout(() => {
            modalMap.invalidateSize();
            if (project.location) {
                setAssignmentMarker(project.location.latitude, project.location.longitude, true);
                modalMap.setView(
                    [Number(project.location.latitude), Number(project.location.longitude)],
                    Math.max(modalMap.getZoom(), 12),
                );
            } else {
                assignmentMarker = null;
                modalMap.setView(defaultCenter, 5);
                document.getElementById('locationPreview').textContent = 'Select a point on the map to preview its coordinates.';
            }
        }, 100);
    }

    async function openProjectLocationRegistration() {
        modalProject = null;
        const form = document.getElementById('locationForm');
        form.reset();
        document.getElementById('locationProjectId').value = '';
        document.getElementById('locationModalTitle').textContent = 'Manage Project Location';
        document.getElementById('locationProjectSelector').classList.remove('hidden');
        document.getElementById('locationDetails').classList.add('hidden');
        document.getElementById('saveLocationButton').classList.add('hidden');
        document.getElementById('removeLocationButton').classList.add('hidden');
        document.getElementById('locationFormErrors').classList.add('hidden');
        document.getElementById('locationAudit').classList.add('hidden');
        document.getElementById('geocodeMessage').classList.add('hidden');
        document.getElementById('geocodeResults').classList.add('hidden');

        if (assignmentMarker) {
            modalMap?.removeLayer(assignmentMarker);
            assignmentMarker = null;
        }

        const modal = document.getElementById('locationModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');

        const projectSelect = document.getElementById('registerProjectSelect');
        const selectionMessage = document.getElementById('projectSelectionMessage');
        projectSelect.disabled = true;
        projectSelect.innerHTML = '<option value="">Loading projects…</option>';
        selectionMessage.textContent = 'Loading projects available to manage…';
        projectsToRegister = [];

        try {
            const url = new URL(config.dataUrl, window.location.origin);
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Unable to load registered projects.');

            projectsToRegister = (data.projects || []).filter((project) => project.can_manage_location);
            projectSelect.innerHTML = '<option value="">Choose a project…</option>';
            projectsToRegister.forEach((project) => {
                const option = document.createElement('option');
                option.value = project.id;
                const locationStatus = project.location ? ' · Location assigned' : ' · No location yet';
                option.textContent = `${project.project_code || project.custom_id} · ${project.project_name}${locationStatus}`;
                projectSelect.append(option);
            });
            if (projectsToRegister.length) {
                projectSelect.disabled = false;
                selectionMessage.textContent = `${projectsToRegister.length} project${projectsToRegister.length === 1 ? '' : 's'} available to manage.`;
            } else {
                projectSelect.innerHTML = '<option value="">No manageable projects available</option>';
                selectionMessage.textContent = config.isSuperadmin
                    ? 'There are no projects available to manage.'
                    : 'There are no projects in your assigned sector available to manage.';
            }
        } catch (error) {
            projectSelect.innerHTML = '<option value="">Projects could not be loaded</option>';
            selectionMessage.textContent = error.message || 'Unable to load registered projects.';
        }
    }

    function closeModal() {
        const modal = document.getElementById('locationModal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    }

    function setAssignmentMarker(latitude, longitude, updateFields = true) {
        const lat = Number(latitude);
        const lng = Number(longitude);
        if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) return;
        const point = [lat, lng];
        if (!modalMap) return;
        if (assignmentMarker) {
            assignmentMarker.setLatLng(point);
        } else {
            assignmentMarker = L.marker(point, { draggable: true, icon: markerIcon(null) }).addTo(modalMap);
            assignmentMarker.on('dragend', () => {
                const moved = assignmentMarker.getLatLng();
                setAssignmentMarker(moved.lat, moved.lng);
            });
        }
        if (updateFields) {
            document.getElementById('locationLatitude').value = lat.toFixed(7);
            document.getElementById('locationLongitude').value = lng.toFixed(7);
        }
        document.getElementById('locationPreview').textContent = `Selected coordinates: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
    }

    function initializeAssignmentMap() {
        modalMap = L.map('assignmentMap', { scrollWheelZoom: true }).setView(defaultCenter, 5);
        const osmTiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: osmAttribution,
        });
        const voyagerTiles = L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
            maxZoom: 19,
            attribution: `${osmAttribution} | &copy; <a href="https://carto.com/attributions">CARTO</a>`,
        });
        let usingVoyagerTiles = false;
        osmTiles.on('tileerror', () => {
            if (usingVoyagerTiles || !modalMap.hasLayer(osmTiles)) return;
            usingVoyagerTiles = true;
            modalMap.removeLayer(osmTiles);
            voyagerTiles.addTo(modalMap);
        });
        voyagerTiles.on('tileerror', () => {
            const error = document.getElementById('assignmentMapError');
            error.textContent = 'Map tiles could not be loaded. Check your connection or enter the coordinates manually.';
            error.classList.remove('hidden');
        });
        osmTiles.addTo(modalMap);
        modalMap.on('click', (event) => setAssignmentMarker(event.latlng.lat, event.latlng.lng));
    }

    async function searchGeocoder() {
        const query = document.getElementById('geocodeSearch').value.trim();
        const message = document.getElementById('geocodeMessage');
        const resultsBox = document.getElementById('geocodeResults');
        const button = document.getElementById('geocodeButton');
        if (!query) {
            message.textContent = 'Enter a city, site or address to search.';
            message.classList.remove('hidden');
            return;
        }

        button.disabled = true;
        message.textContent = 'Searching OpenStreetMap…';
        message.classList.remove('hidden');
        resultsBox.classList.add('hidden');
        try {
            const wait = Math.max(0, 1100 - (Date.now() - lastGeocodeAt));
            if (wait) await new Promise((resolve) => window.setTimeout(resolve, wait));
            const url = new URL(config.geocodeUrl, window.location.origin);
            url.searchParams.set('q', query);
            lastGeocodeAt = Date.now();
            const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const places = await response.json();
            if (!response.ok) throw new Error(places.message || 'The place search service is unavailable. You can still select a point directly on the map.');
            if (!places.length) {
                message.textContent = 'No matching places found. Try a more specific search or click the map.';
                return;
            }
            resultsBox.innerHTML = places.map((place, index) => `
                <button type="button" class="geocode-result-item" data-geocode-index="${index}">
                    <span class="font-bold text-slate-800 dark:text-slate-100">${escapeHtml(place.name || place.display_name.split(',')[0])}</span>
                    <span class="mt-0.5 block text-[9px] text-slate-500 dark:text-slate-400">${escapeHtml(place.display_name)}</span>
                </button>`).join('');
            resultsBox.places = places;
            resultsBox.classList.remove('hidden');
            message.textContent = `Choose a result. Search powered by OpenStreetMap Nominatim.`;
        } catch (error) {
            message.textContent = error.message || 'Unable to search for that place.';
        } finally {
            button.disabled = false;
        }
    }

    function chooseGeocodeResult(place) {
        const address = place.address || {};
        const firstValue = (...keys) => keys.map((key) => address[key]).find(Boolean) || '';
        const form = document.getElementById('locationForm');
        form.elements.namedItem('country').value = firstValue('country');
        form.elements.namedItem('region').value = firstValue('state', 'region', 'province');
        form.elements.namedItem('city').value = firstValue('city', 'town', 'village', 'municipality', 'county');
        form.elements.namedItem('specific_location').value = place.name || place.display_name.split(',')[0];
        form.elements.namedItem('full_address').value = place.display_name;
        setAssignmentMarker(place.lat, place.lon);
        modalMap.setView([Number(place.lat), Number(place.lon)], 14);
        document.getElementById('geocodeResults').classList.add('hidden');
    }

    async function saveLocation(event) {
        event.preventDefault();
        if (!modalProject) {
            document.getElementById('locationFormErrors').textContent = 'Select an existing project before saving its location.';
            document.getElementById('locationFormErrors').classList.remove('hidden');
            return;
        }
        const form = event.currentTarget;
        const button = document.getElementById('saveLocationButton');
        const errors = document.getElementById('locationFormErrors');
        errors.classList.add('hidden');
        const fields = Object.fromEntries(new FormData(form).entries());
        const projectId = fields.project_id;
        delete fields.project_id;
        button.disabled = true;
        try {
            const response = await fetch(projectLocationUrl(config.saveUrl, projectId), {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(fields),
            });
            const data = await response.json();
            if (!response.ok) {
                const validationErrors = Object.values(data.errors || {}).flat().join(' ');
                throw new Error(validationErrors || data.message || 'Unable to save this location.');
            }
            closeModal();
            showToast(data.message || 'Project location saved.');
            await loadProjects();
        } catch (error) {
            errors.textContent = error.message || 'Unable to save this location.';
            errors.classList.remove('hidden');
        } finally {
            button.disabled = false;
        }
    }

    async function removeLocation() {
        if (!modalProject || !window.confirm(`Remove the location assigned to "${modalProject.project_name}"?`)) return;
        const button = document.getElementById('removeLocationButton');
        button.disabled = true;
        try {
            const response = await fetch(projectLocationUrl(config.removeUrl, modalProject.id), {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Unable to remove this location.');
            closeModal();
            showToast(data.message || 'Project location removed.');
            await loadProjects();
        } catch (error) {
            showToast(error.message || 'Unable to remove this location.', true);
        } finally {
            button.disabled = false;
        }
    }

    searchInput.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => loadProjects(), 250);
    });
    filterElements.forEach((element) => element.addEventListener('change', () => {
        if (element.id === 'locationBusinessUnit') syncSectorOptions();
        loadProjects();
    }));
    document.getElementById('clearLocationFilters').addEventListener('click', () => {
        searchInput.value = '';
        filterElements.forEach((element) => { element.value = ''; });
        syncSectorOptions();
        loadProjects();
    });
    document.getElementById('focusProject').addEventListener('change', (event) => focusProject(event.currentTarget.value));
    document.getElementById('showMapView').addEventListener('click', () => switchView(true));
    document.getElementById('showListView').addEventListener('click', () => switchView(false));
    document.getElementById('mapLayerSelect').addEventListener('change', (event) => {
        map.removeLayer(activeLayer);
        activeLayer = layers[event.currentTarget.value] || layers.osm;
        activeLayer.addTo(map);
    });
    document.getElementById('resetMapView').addEventListener('click', fitVisibleMarkers);
    document.getElementById('fullscreenMap').addEventListener('click', async () => {
        try {
            if (!document.fullscreenElement) await mapContainer.requestFullscreen();
            else await document.exitFullscreen();
            window.setTimeout(() => map.invalidateSize(), 100);
        } catch (error) {
            showToast('Fullscreen mode is not available in this browser.', true);
        }
    });
    document.addEventListener('fullscreenchange', () => window.setTimeout(() => map.invalidateSize(), 100));
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const project = projects.find((entry) => String(entry.id) === button.dataset.projectId);
        if (!project) return;
        if (button.dataset.action === 'focus') focusProject(project.id);
        if (button.dataset.action === 'manage' && project.can_manage_location) fillModalProject(project);
    });

    if (config.canManageLocations) {
        document.getElementById('registerProjectLocation').addEventListener('click', openProjectLocationRegistration);
        document.getElementById('registerProjectSelect').addEventListener('change', (event) => {
            const project = projectsToRegister.find((entry) => String(entry.id) === event.currentTarget.value);
            if (project) {
                fillModalProject(project, true);
                return;
            }

            modalProject = null;
            document.getElementById('locationProjectId').value = '';
            document.getElementById('locationDetails').classList.add('hidden');
            document.getElementById('saveLocationButton').classList.add('hidden');
            document.getElementById('locationModalTitle').textContent = 'Manage Project Location';
            document.getElementById('projectSelectionMessage').textContent = 'Choose a project to manage its location.';
            document.getElementById('removeLocationButton').classList.add('hidden');
            if (assignmentMarker) {
                modalMap?.removeLayer(assignmentMarker);
                assignmentMarker = null;
            }
        });
        document.getElementById('locationForm').addEventListener('submit', saveLocation);
        document.getElementById('geocodeButton').addEventListener('click', searchGeocoder);
        document.getElementById('geocodeSearch').addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                searchGeocoder();
            }
        });
        document.getElementById('geocodeResults').addEventListener('click', (event) => {
            const button = event.target.closest('[data-geocode-index]');
            if (!button) return;
            const places = document.getElementById('geocodeResults').places || [];
            chooseGeocodeResult(places[Number(button.dataset.geocodeIndex)]);
        });
        ['locationLatitude', 'locationLongitude'].forEach((id) => {
            document.getElementById(id).addEventListener('change', () => {
                const latitude = document.getElementById('locationLatitude').value;
                const longitude = document.getElementById('locationLongitude').value;
                if (latitude !== '' && longitude !== '') {
                    setAssignmentMarker(latitude, longitude);
                    modalMap.setView([Number(latitude), Number(longitude)], 14);
                }
            });
        });
        document.getElementById('removeLocationButton').addEventListener('click', removeLocation);
        document.getElementById('closeLocationModal').addEventListener('click', closeModal);
        document.getElementById('cancelLocationModal').addEventListener('click', closeModal);
        document.getElementById('locationModal').addEventListener('click', (event) => {
            if (event.target.id === 'locationModal') closeModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') closeModal();
        });
    }

    document.addEventListener('app:theme-change', () => {
        window.setTimeout(() => {
            map.invalidateSize();
            if (modalMap && !document.getElementById('locationModal').classList.contains('hidden')) modalMap.invalidateSize();
        }, 100);
    });

    loadProjects({ initial: true });
}
