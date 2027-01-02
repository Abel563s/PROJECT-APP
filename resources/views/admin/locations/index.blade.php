<x-app-layout>
    <div class="mx-auto w-full max-w-[1800px] space-y-5 px-4 py-5 font-inter sm:px-6 lg:px-8" id="locationsPage">
        <header class="grid grid-cols-1 items-center gap-4 border-b border-slate-100 pb-3 dark:border-slate-700 lg:grid-cols-[minmax(0,1fr)_auto]">
            <div class="flex items-center gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-white shadow-lg shadow-slate-900/20">
                    <i data-lucide="map-pin" class="h-4 w-4"></i>
                </div>
                <div>
                    <h1 class="text-xl font-bold leading-none tracking-tight text-slate-900 dark:text-slate-100 font-outfit">
                        Project <span class="font-black text-slate-900 dark:text-slate-100">Locations</span>
                    </h1>
                    <p class="mt-1 text-[8px] font-black uppercase tracking-[0.3em] text-[#00ADC5]">Geographical Project Directory</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                @if($canManageLocations)
                    <button id="registerProjectLocation" type="button"
                        class="group/btn relative overflow-hidden rounded-xl bg-slate-900 px-5 py-2.5 text-[9px] font-black uppercase tracking-widest text-white shadow-lg shadow-slate-900/20 transition-all hover:scale-105 active:scale-95">
                        <div class="absolute inset-0 translate-x-[-100%] bg-gradient-to-r from-[#00ADC5] to-blue-500 transition-transform duration-500 group-hover/btn:translate-x-0"></div>
                        <span class="relative flex items-center gap-1.5">
                            <i data-lucide="map-pin-plus" class="h-3.5 w-3.5"></i>
                            Manage Project Location
                        </span>
                    </button>
                @endif
            </div>
        </header>

        <section class="grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Location statistics">
            <article class="location-kpi">
                <span class="location-kpi-icon bg-cyan-50 text-[#00515F] dark:bg-cyan-950/50 dark:text-cyan-300"><i data-lucide="briefcase-business" class="h-4 w-4"></i></span>
                <div><p class="location-kpi-label">Registered Projects</p><p class="location-kpi-value" id="kpiTotal">—</p></div>
            </article>
            <article class="location-kpi">
                <span class="location-kpi-icon bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300"><i data-lucide="map-pinned" class="h-4 w-4"></i></span>
                <div><p class="location-kpi-label">Projects with Locations</p><p class="location-kpi-value" id="kpiMapped">—</p></div>
            </article>
            <article class="location-kpi">
                <span class="location-kpi-icon bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300"><i data-lucide="map-pin-off" class="h-4 w-4"></i></span>
                <div><p class="location-kpi-label">Awaiting Assignment</p><p class="location-kpi-value" id="kpiUnassigned">—</p></div>
            </article>
            <article class="location-kpi">
                <span class="location-kpi-icon bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300"><i data-lucide="globe-2" class="h-4 w-4"></i></span>
                <div><p class="location-kpi-label">Geographical Coverage</p><p class="location-kpi-value"><span id="kpiCoverage">—</span><span class="ml-1 text-[10px] font-bold text-slate-400">regions / countries</span></p></div>
            </article>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:p-4" aria-label="Project filters">
            <div class="overflow-x-auto pb-2 custom-scrollbar">
                <div class="flex w-max min-w-full items-end gap-3">
                <label class="w-64 shrink-0 space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Search Projects or Locations</span>
                    <span class="relative block">
                        <i data-lucide="search" class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                        <input id="locationSearch" type="search" class="w-full rounded-lg border border-slate-200 bg-slate-50 py-2 pl-9 pr-3 text-xs font-bold text-slate-700 placeholder:text-slate-400 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:focus:bg-slate-900" placeholder="Name, code, city or address" autocomplete="off">
                    </span>
                </label>
                <label class="w-44 shrink-0 space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Business Unit</span>
                    <select id="locationBusinessUnit" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:focus:bg-slate-900">
                        <option value="">All Business Units</option>
                        @foreach($businessUnits as $businessUnit)
                            <option value="{{ $businessUnit->id }}">{{ $businessUnit->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="w-40 shrink-0 space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Sector</span>
                    <select id="locationSector" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:focus:bg-slate-900">
                        <option value="">All Sectors</option>
                        @foreach($sectors as $sector)
                            <option value="{{ $sector->id }}" data-business-unit="{{ $sector->business_unit_id }}">{{ $sector->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="w-36 shrink-0 space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Project Status</span>
                    <select id="locationStatus" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:focus:bg-slate-900">
                        <option value="">All Statuses</option>
                        @foreach($statuses as $status)
                            <option value="{{ $status }}">{{ \Illuminate\Support\Str::headline($status) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="w-44 shrink-0 space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Project Category</span>
                    <select id="locationType" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:focus:bg-slate-900">
                        <option value="">All Categories</option>
                        @foreach($projectTypes as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="w-48 shrink-0 space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Location Assignment</span>
                    <select id="locationAssignmentStatus" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:focus:bg-slate-900">
                        <option value="">All Projects</option>
                        <option value="assigned">Location Assigned</option>
                        <option value="unassigned">Awaiting Assignment</option>
                    </select>
                </label>
                <label class="w-60 shrink-0 space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Focus on a Project</span>
                    <select id="focusProject" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:focus:bg-slate-900">
                        <option value="">Select a project to locate…</option>
                    </select>
                </label>
                <div class="shrink-0">
                    <button id="clearLocationFilters" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[9px] font-black uppercase tracking-widest text-rose-600 transition hover:bg-rose-500 hover:text-white dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-300 dark:hover:bg-rose-600 dark:hover:text-white">
                        <i data-lucide="x" class="h-3.5 w-3.5"></i> Clear Filters
                    </button>
                </div>
                </div>
            </div>
        </section>

        <div id="locationLoadError" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-700 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-300" role="alert"></div>
        <div id="locationLoading" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-label="Loading project location dashboard">
            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                @foreach(range(1, 4) as $skeleton)
                    <div class="h-[68px] animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800"></div>
                @endforeach
            </div>
            <div class="mt-4 grid min-h-[420px] grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_280px]">
                <div class="animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800"></div>
                <div class="hidden space-y-4 xl:block">
                    <div class="h-28 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800"></div>
                    <div class="h-36 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800"></div>
                    <div class="h-36 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800"></div>
                </div>
            </div>
            <p class="mt-3 text-center text-[10px] font-bold text-slate-400">Loading project locations…</p>
        </div>

        <section id="locationWorkspace" class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-slate-100" id="workspaceTitle">Geographical project map</h2>
                    <p class="mt-0.5 text-[10px] font-semibold text-slate-500 dark:text-slate-400"><span id="resultCount">0</span> projects in the current view</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <label class="sr-only" for="mapLayerSelect">Map style</label>
                    <select id="mapLayerSelect" class="rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-[10px] font-bold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                        <option value="osm">OpenStreetMap</option>
                        <option value="voyager">Voyager</option>
                    </select>
                    <button id="resetMapView" type="button" class="location-action-button" title="Reset map view"><i data-lucide="locate-fixed" class="h-3.5 w-3.5"></i><span class="hidden sm:inline">Reset view</span></button>
                    <button id="fullscreenMap" type="button" class="location-action-button" title="View map fullscreen"><i data-lucide="maximize" class="h-3.5 w-3.5"></i><span class="hidden sm:inline">Fullscreen</span></button>
                    <div class="ml-1 inline-flex rounded-xl border border-slate-200 bg-slate-50 p-1 dark:border-slate-700 dark:bg-slate-800" role="group" aria-label="Project display mode">
                        <button id="showMapView" type="button" class="location-view-toggle is-active"><i data-lucide="map" class="h-3.5 w-3.5"></i> Map</button>
                        <button id="showListView" type="button" class="location-view-toggle"><i data-lucide="list" class="h-3.5 w-3.5"></i> List</button>
                    </div>
                </div>
            </div>

            <div id="mapView" class="grid min-h-[560px] grid-cols-1 xl:grid-cols-[minmax(0,1fr)_280px]">
                <div class="relative min-h-[440px] border-b border-slate-200 xl:min-h-[620px] xl:border-b-0 xl:border-r dark:border-slate-700">
                    <div id="projectMap" class="location-map h-full min-h-[440px] xl:min-h-[620px]" aria-label="Interactive map of registered projects"></div>
                    <div id="mapEmptyState" class="pointer-events-none absolute inset-0 z-[500] hidden items-center justify-center bg-white/70 p-6 text-center backdrop-blur-[1px] dark:bg-slate-950/70">
                        <div class="max-w-sm rounded-2xl border border-slate-200 bg-white p-6 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-cyan-50 text-[#00515F] dark:bg-cyan-950 dark:text-cyan-300"><i data-lucide="map-pin-off" class="h-5 w-5"></i></span>
                            <h3 class="mt-3 text-sm font-black text-slate-900 dark:text-slate-100">No mapped projects in this view</h3>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Adjust your filters or assign locations to projects waiting for coordinates.</p>
                        </div>
                    </div>
                </div>
                <aside class="space-y-5 p-4 sm:p-5" aria-label="Map legend and regional distribution">
                    <div>
                        <h3 class="text-[10px] font-black uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">Project status</h3>
                        <div class="mt-3 grid grid-cols-2 gap-2 text-[10px] font-bold text-slate-600 dark:text-slate-300">
                            <span class="inline-flex items-center gap-2"><i class="location-legend-dot bg-[#22c55e]"></i> Completed</span>
                            <span class="inline-flex items-center gap-2"><i class="location-legend-dot bg-[#eab308]"></i> In Progress</span>
                            <span class="inline-flex items-center gap-2"><i class="location-legend-dot bg-[#f43f5e]"></i> Suspended</span>
                            <span class="inline-flex items-center gap-2"><i class="location-legend-dot bg-[#00ADC5]"></i> Other statuses</span>
                        </div>
                        <p class="mt-3 text-[9px] font-medium text-slate-400">Nearby projects cluster together. Select a marker or cluster to explore.</p>
                    </div>
                    <div>
                        <div class="flex items-center justify-between">
                            <h3 class="text-[10px] font-black uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">By city / zone</h3>
                            <span class="text-[9px] font-bold text-slate-400">Mapped</span>
                        </div>
                        <div id="cityDistribution" class="mt-2 space-y-2"><p class="text-[10px] text-slate-400">Loading distribution…</p></div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between">
                            <h3 class="text-[10px] font-black uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">By region / country</h3>
                            <span class="text-[9px] font-bold text-slate-400">Mapped</span>
                        </div>
                        <div id="regionDistribution" class="mt-2 space-y-2"><p class="text-[10px] text-slate-400">Loading distribution…</p></div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between">
                            <h3 class="text-[10px] font-black uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">By Business Unit</h3>
                            <span class="text-[9px] font-bold text-slate-400">Projects</span>
                        </div>
                        <div id="businessUnitDistribution" class="mt-2 space-y-2"><p class="text-[10px] text-slate-400">Loading distribution…</p></div>
                    </div>
                </aside>
            </div>

            <div id="listView" class="hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-[1050px] w-full text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/80">
                            <tr class="text-[9px] font-black uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <th class="px-4 py-3">Project Code</th><th class="px-4 py-3">Project Name</th><th class="px-4 py-3">Business Unit</th><th class="px-4 py-3">Sector</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Location</th><th class="px-4 py-3">Coordinates</th><th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="locationProjectRows" class="divide-y divide-slate-100 dark:divide-slate-800"></tbody>
                    </table>
                </div>
                <div id="listEmptyState" class="hidden px-5 py-16 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300"><i data-lucide="folder-search" class="h-5 w-5"></i></span>
                    <h3 class="mt-3 text-sm font-black text-slate-800 dark:text-slate-100">No projects match these filters</h3>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Try a different search or clear some filters.</p>
                </div>
            </div>
        </section>
    </div>

    @if($canManageLocations)
        <div id="locationModal" class="fixed inset-0 z-[2000] hidden items-center justify-center bg-slate-950/60 p-2 backdrop-blur-sm sm:p-5" role="dialog" aria-modal="true" aria-labelledby="locationModalTitle">
            <div class="location-modal-panel flex max-h-[96vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-700">
                    <div>
                        <p class="text-[9px] font-black uppercase tracking-[0.18em] text-[#00ADC5]">Authorized location management</p>
                        <h2 id="locationModalTitle" class="mt-0.5 text-lg font-black text-slate-900 dark:text-slate-100">Manage Project Location</h2>
                        <p class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">Search, click the map or drag the marker to select precise coordinates.</p>
                    </div>
                    <button id="closeLocationModal" type="button" class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="Close location form"><i data-lucide="x" class="h-4 w-4"></i></button>
                </div>
                <form id="locationForm" class="min-h-0 overflow-y-auto p-4 sm:p-5">
                    <input type="hidden" name="project_id" id="locationProjectId">
                    <div id="locationProjectSelector" class="mb-4 hidden">
                        <label class="location-form-label" for="registerProjectSelect">Select a registered project</label>
                        <select id="registerProjectSelect" class="location-modal-input">
                            <option value="">Loading projects…</option>
                        </select>
                        <p id="projectSelectionMessage" class="mt-1 text-[10px] font-semibold text-slate-500 dark:text-slate-400" role="status">Choose an existing project to add its location.</p>
                    </div>

                    <div id="locationDetails" class="hidden">
                        <div id="locationProjectSummary" class="mb-4 grid grid-cols-2 gap-2 rounded-xl border border-cyan-100 bg-cyan-50/70 p-3 dark:border-cyan-900/70 dark:bg-cyan-950/30 sm:grid-cols-4">
                            <div class="col-span-2"><p class="location-form-label">Project</p><p id="modalProjectName" class="truncate text-xs font-black text-slate-900 dark:text-slate-100">—</p></div>
                            <div><p class="location-form-label">Project Code / ID</p><p id="modalProjectCode" class="text-xs font-bold text-slate-700 dark:text-slate-200">—</p></div>
                            <div><p class="location-form-label">Business Unit · Status</p><p id="modalProjectMeta" class="truncate text-xs font-bold text-slate-700 dark:text-slate-200">—</p></div>
                        </div>
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.2fr)_minmax(300px,0.8fr)]">
                        <div class="space-y-3">
                            <div>
                                <label class="location-form-label" for="geocodeSearch">Find an address or place</label>
                                <div class="flex gap-2">
                                    <input id="geocodeSearch" type="search" class="location-modal-input min-w-0 flex-1" placeholder="Search a city, site or address" autocomplete="off">
                                    <button id="geocodeButton" type="button" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-[#00515F] px-3 text-[10px] font-black text-white transition hover:bg-[#006c7c]"><i data-lucide="search" class="h-3.5 w-3.5"></i> Search</button>
                                </div>
                                <p id="geocodeMessage" class="mt-1 hidden text-[10px] font-semibold text-slate-500 dark:text-slate-400" role="status"></p>
                                <div id="geocodeResults" class="mt-2 hidden max-h-36 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-800"></div>
                            </div>
                            <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                                <div id="assignmentMap" class="h-[270px] w-full sm:h-[320px]" aria-label="Select project coordinates on map"></div>
                                <p class="border-t border-slate-100 bg-slate-50 px-3 py-2 text-[9px] font-medium text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400">Map data © OpenStreetMap contributors. Click or drag the pin to refine the location.</p>
                            </div>
                            <p id="assignmentMapError" class="hidden text-[10px] font-semibold text-rose-600 dark:text-rose-300" role="status"></p>
                            <div class="grid grid-cols-2 gap-3">
                                <label><span class="location-form-label">Latitude</span><input id="locationLatitude" name="latitude" type="number" step="any" min="-90" max="90" required class="location-modal-input" placeholder="e.g. 9.03"></label>
                                <label><span class="location-form-label">Longitude</span><input id="locationLongitude" name="longitude" type="number" step="any" min="-180" max="180" required class="location-modal-input" placeholder="e.g. 38.74"></label>
                            </div>
                            <p id="locationPreview" class="rounded-lg bg-slate-50 px-3 py-2 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">Select a point on the map to preview its coordinates.</p>
                        </div>

                        <div class="space-y-3">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label class="sm:col-span-2"><span class="location-form-label">Country <span class="text-rose-500">*</span></span><input name="country" type="text" required maxlength="100" class="location-modal-input" placeholder="Country"></label>
                                <label><span class="location-form-label">Region / State</span><input name="region" type="text" maxlength="150" class="location-modal-input" placeholder="Region or state"></label>
                                <label><span class="location-form-label">City / Zone</span><input name="city" type="text" maxlength="150" class="location-modal-input" placeholder="City or zone"></label>
                                <label class="sm:col-span-2"><span class="location-form-label">Specific Location / Project Site <span class="text-rose-500">*</span></span><input name="specific_location" type="text" required maxlength="255" class="location-modal-input" placeholder="Project site or facility"></label>
                                <label class="sm:col-span-2"><span class="location-form-label">Full Address <span class="font-medium normal-case tracking-normal text-slate-400">(optional)</span></span><textarea name="full_address" rows="3" maxlength="2000" class="location-modal-input resize-y" placeholder="Street address, landmark or additional directions"></textarea></label>
                            </div>
                            <div id="locationAudit" class="hidden rounded-xl border border-slate-200 bg-slate-50 p-3 text-[9px] font-semibold leading-5 text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400"></div>
                            <div id="locationFormErrors" class="hidden rounded-lg border border-rose-200 bg-rose-50 p-3 text-[10px] font-bold text-rose-700 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-300" role="alert"></div>
                        </div>
                    </div>
                    </div>
                    <div class="sticky bottom-0 mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-white/95 pt-3 backdrop-blur dark:border-slate-700 dark:bg-slate-900/95">
                        <button id="removeLocationButton" type="button" class="hidden inline-flex items-center gap-1.5 rounded-lg border border-rose-200 px-3 py-2 text-[10px] font-black text-rose-700 transition hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/50"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i> Remove location</button>
                        <div class="ml-auto flex items-center gap-2">
                            <button id="cancelLocationModal" type="button" class="rounded-lg border border-slate-200 px-4 py-2 text-[10px] font-black text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Cancel</button>
                            <button id="saveLocationButton" type="submit" class="hidden inline-flex items-center gap-2 rounded-lg bg-[#00515F] px-4 py-2 text-[10px] font-black text-white shadow-sm transition hover:bg-[#006c7c] disabled:cursor-wait disabled:opacity-60"><i data-lucide="save" class="h-3.5 w-3.5"></i> Save Location</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div id="locationToast" class="pointer-events-none fixed bottom-5 right-5 z-[120] hidden max-w-sm rounded-xl border px-4 py-3 text-xs font-bold shadow-xl" role="status" aria-live="polite"></div>

    <script type="application/json" id="locationsConfig">{!! json_encode([
        'dataUrl' => route('admin.locations.data'),
        'geocodeUrl' => route('admin.locations.geocode'),
        'saveUrl' => route('admin.locations.save', ['project' => '__PROJECT_ID__']),
        'removeUrl' => route('admin.locations.remove', ['project' => '__PROJECT_ID__']),
        'projectUrl' => route('admin.projects.show', ['project' => '__PROJECT_ID__']),
        'projectIndexUrl' => route('admin.projects.index'),
        'canManageLocations' => $canManageLocations,
        'isSuperadmin' => $isSuperadmin,
        'canViewBudget' => $canViewBudget,
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}</script>
</x-app-layout>
