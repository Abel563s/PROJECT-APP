<x-app-layout>
    <div class="py-4 px-4 lg:px-6 space-y-4 w-full max-w-none font-inter">

        <!-- Compact Header -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 pb-3 border-b border-slate-100 items-center">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-slate-900 flex items-center justify-center text-white shadow-lg shadow-slate-900/20">
                    <i data-lucide="layers" class="w-4 h-4"></i>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-slate-900 tracking-tight font-outfit leading-none">
                        Project <span class="font-black text-slate-900">Registry</span>
                    </h2>
                    <p class="text-[8px] font-black text-[#00ADC5] uppercase tracking-[0.3em] mt-1">Operational Matrix Archive</p>
                </div>
            </div>

            <div class="flex justify-center">
                <div class="inline-flex items-center gap-2 px-3 py-1.5 bg-gradient-to-b from-[#00515f] to-black rounded-lg shadow-sm border border-white/10">
                    <i data-lucide="layers" class="w-3.5 h-3.5 text-white/90"></i>
                    <span class="text-base font-black text-white tracking-tight">{{ $projects->total() }}</span>
                    <span class="text-[9px] font-black text-white/80 uppercase tracking-wider">Projects Registered</span>
                </div>
            </div>

            <div class="flex justify-end">
                <a href="{{ route('admin.projects.export', request()->query()) }}"
                    class="mr-2 relative px-4 py-2.5 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl font-black text-[9px] uppercase tracking-widest transition-all hover:bg-emerald-100 hover:border-emerald-300 active:scale-95 shadow-sm">
                    <span class="relative flex items-center gap-1.5">
                        <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                        Export Excel
                    </span>
                </a>
                @if(auth()->user()->isAdmin() || auth()->user()->isSuperadmin())
                <button onclick="openProjectImportModal()"
                    class="group/btn relative px-4 py-2.5 bg-white border border-[#00515f]/20 text-[#00515f] rounded-xl font-black text-[9px] uppercase tracking-widest overflow-hidden transition-all hover:bg-cyan-50 hover:border-[#00ADC5]/40 active:scale-95 shadow-sm">
                    <span class="relative flex items-center gap-1.5">
                        <i data-lucide="file-up" class="w-3.5 h-3.5"></i>
                        Import Projects
                    </span>
                </button>
                <button onclick="openCreateModal()"
                    class="group/btn relative px-5 py-2.5 bg-slate-900 text-white rounded-xl font-black text-[9px] uppercase tracking-widest overflow-hidden transition-all hover:scale-105 active:scale-95 shadow-lg shadow-slate-900/20">
                    <div class="absolute inset-0 bg-gradient-to-r from-[#00ADC5] to-blue-500 translate-x-[-100%] group-hover/btn:translate-x-0 transition-transform duration-500"></div>
                    <span class="relative flex items-center gap-1.5">
                        <i data-lucide="plus" class="w-3 h-3"></i>
                        New Project
                    </span>
                </button>
                @endif
                <button onclick="openAcronymModal()"
                    class="ml-2 relative px-3 py-2.5 bg-white border border-slate-200 rounded-xl font-black text-[9px] uppercase tracking-widest text-slate-600 transition-all hover:bg-slate-50 hover:text-[#00515f] hover:border-[#00515f]/30 shadow-sm">
                    <span class="relative flex items-center gap-1.5">
                        <i data-lucide="alert-circle" class="w-3.5 h-3.5"></i>
                        Acronyms
                    </span>
                </button>
            </div>
        </div>

        <!-- Search & Filter -->
        <form id="projectsFilterForm" action="{{ route('admin.projects.index') }}" method="GET" class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm">
            @php
                $hasActiveFilters = request()->anyFilled(['search', 'business_unit_id', 'sector_id', 'project_sector', 'delivery_method', 'consultant_type', 'budget_performance', 'cost_performance', 'schedule_performance', 'project_status']);
                $hasAdvancedFilters = request()->anyFilled(['delivery_method', 'consultant_type', 'budget_performance', 'cost_performance', 'schedule_performance', 'project_status']);
                $selectedBusinessUnitFilterId = \App\Support\ProjectOrganizationFilters::effectiveBusinessUnitId(request());
            @endphp
            <div class="admin-filter-grid gap-3">
                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Search Projects</span>
                    <span class="relative block">
                        <i data-lucide="search" class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                        <input type="text" name="search" value="{{ request('search') }}" onchange="this.form.requestSubmit()"
                            placeholder="Search by name, code or protocol..."
                            class="w-full rounded-lg border border-slate-200 bg-slate-50 py-2 pl-9 pr-3 text-xs font-bold text-slate-700 placeholder:text-slate-400 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                    </span>
                </label>

                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Business Unit</span>
                    <select name="business_unit_id" onchange="this.form.querySelector('[name=sector_id]').value=''; this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All Business Units</option>
                        @foreach($businessUnits as $businessUnit)
                            <option value="{{ $businessUnit->id }}" @selected($selectedBusinessUnitFilterId == $businessUnit->id)>{{ $businessUnit->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Organizational Sector</span>
                    <select name="sector_id" onchange="this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All Sectors</option>
                        @foreach($sectors as $sector)
                            <option value="{{ $sector->id }}" @selected(request('sector_id') == $sector->id)>{{ $sector->name }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="flex flex-wrap items-center justify-start gap-2 xl:justify-end">
                    <button type="button" aria-controls="projectAdvancedFilters" aria-expanded="{{ $hasAdvancedFilters ? 'true' : 'false' }}"
                        onclick="toggleProjectAdvancedFilters(this)"
                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-[9px] font-bold text-slate-600 transition hover:border-cyan-200 hover:bg-cyan-50 hover:text-[#00515f]">
                        <i data-lucide="sliders-horizontal" class="h-3.5 w-3.5"></i>
                        More filters
                        <i data-lucide="chevron-down" class="project-filter-chevron h-3.5 w-3.5 transition-transform {{ $hasAdvancedFilters ? 'rotate-180' : '' }}"></i>
                    </button>
                    @if($hasActiveFilters)
                        <a href="{{ route('admin.projects.index') }}" class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[9px] font-black uppercase tracking-widest text-rose-600 transition hover:bg-rose-500 hover:text-white">
                            <i data-lucide="x" class="h-3.5 w-3.5"></i>Clear filters
                        </a>
                    @endif
                </div>

                <div id="projectAdvancedFilters" class="admin-filter-advanced-panel {{ $hasAdvancedFilters ? '' : 'hidden' }} rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                    <div class="admin-filter-advanced-grid gap-3">
                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Project Sector</span>
                    <select name="project_sector" onchange="this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All Sectors</option>
                        @foreach(['Building', 'Fit-Out', 'Infrastructure', 'Water & Energy'] as $sector)
                            <option value="{{ $sector }}" {{ request('project_sector') == $sector ? 'selected' : '' }}>{{ $sector }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Delivery Method</span>
                    <select name="delivery_method" onchange="this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All Methods</option>
                        @foreach(['DB', 'DBB'] as $method)
                            <option value="{{ $method }}" {{ request('delivery_method') == $method ? 'selected' : '' }}>{{ $method }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Consultant Type</span>
                    <select name="consultant_type" onchange="this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All Types</option>
                        @foreach(['Government', 'Private', 'Client / Engineering Team'] as $type)
                            <option value="{{ $type }}" {{ request('consultant_type') == $type ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Budget Performance</span>
                    <select name="budget_performance" onchange="this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All</option>
                        <option value="Above Budget" {{ request('budget_performance') == 'Above Budget' ? 'selected' : '' }}>Above Budget</option>
                        <option value="Under Budget" {{ request('budget_performance') == 'Under Budget' ? 'selected' : '' }}>Under Budget</option>
                        <option value="On Budget" {{ request('budget_performance') == 'On Budget' ? 'selected' : '' }}>On Budget</option>
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Cost Performance</span>
                    <select name="cost_performance" onchange="this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All</option>
                        <option value="Above Allowable Cost" {{ request('cost_performance') == 'Above Allowable Cost' ? 'selected' : '' }}>Above Allowable Cost</option>
                        <option value="Below Allowable Cost" {{ request('cost_performance') == 'Below Allowable Cost' ? 'selected' : '' }}>Below Allowable Cost</option>
                        <option value="Within Allowable Cost" {{ request('cost_performance') == 'Within Allowable Cost' ? 'selected' : '' }}>Within Allowable Cost</option>
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Schedule Performance</span>
                    <select name="schedule_performance" onchange="this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All</option>
                        <option value="Behind Schedule" {{ request('schedule_performance') == 'Behind Schedule' ? 'selected' : '' }}>Behind Schedule</option>
                        <option value="Ahead of Schedule" {{ request('schedule_performance') == 'Ahead of Schedule' ? 'selected' : '' }}>Ahead of Schedule</option>
                        <option value="On Schedule" {{ request('schedule_performance') == 'On Schedule' ? 'selected' : '' }}>On Schedule</option>
                    </select>
                </label>

                <label class="space-y-1">
                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400">Project Status</span>
                    <select name="project_status" onchange="this.form.requestSubmit()"
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 focus:border-cyan-300 focus:bg-white focus:ring-cyan-100">
                        <option value="">All</option>
                        <option value="in progress" {{ request('project_status') == 'in progress' ? 'selected' : '' }}>In Progress</option>
                        <option value="completed" {{ request('project_status') == 'completed' ? 'selected' : '' }}>Completed</option>
                        <option value="suspended" {{ request('project_status') == 'suspended' ? 'selected' : '' }}>Suspended</option>
                    </select>
                </label>

                    </div>
                </div>
            </div>
        </form>

        <!-- Data Table -->
        <div class="bg-white rounded-3xl shadow-xl shadow-slate-200/40 border border-slate-50 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-gradient-to-b from-[#00515f] to-black">
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30 text-center">#</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30">Project</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30">Project Type</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30 text-right">Contract Budget</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30">Baseline Start</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30">Baseline Finish</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30">Revised Finish</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30">Duration</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30 text-center">Budget</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30 text-center">Cost</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30 text-center">Schedule</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30 text-center">Project Status</th>
                            <th class="px-6 py-3 text-[9px] font-black text-white uppercase tracking-widest border-b border-[#00515f]/30 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50/50">
                        @forelse($projects as $project)
                            <tr class="group hover:bg-slate-50/80 transition-all duration-300 odd:bg-white even:bg-slate-50/20">
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-100 border border-slate-200 text-slate-900 text-[10px] font-black tabular-nums">{{ $loop->iteration }}</span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="text-xs font-black text-slate-900 leading-tight group-hover:text-[#00ADC5] transition-colors">{{ $project->project_code }}</span>
                                </td>
                                <td class="px-6 py-4">
                                    @php
                                        $typeColors = [
                                            'Building' => 'bg-cyan-100/60 text-cyan-700 border-cyan-200 dark:bg-cyan-950 dark:text-cyan-300 dark:border-cyan-700',
                                            'Fit-Out' => 'bg-violet-100/60 text-violet-700 border-violet-200 dark:bg-violet-950 dark:text-violet-300 dark:border-violet-700',
                                            'Infrastructure' => 'bg-amber-100/60 text-amber-700 border-amber-200 dark:bg-amber-950 dark:text-amber-300 dark:border-amber-700',
                                            'Water & Energy' => 'bg-emerald-100/60 text-emerald-700 border-emerald-200 dark:bg-emerald-950 dark:text-emerald-300 dark:border-emerald-700',
                                        ];
                                        $typeColor = $typeColors[$project->project_type] ?? 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-600';

                                        $typeAcronyms = [
                                            'Building' => 'B',
                                            'Fit-Out' => 'FO',
                                            'Infrastructure' => 'I',
                                            'Water & Energy' => 'W&E',
                                        ];
                                        $typeAcronym = $typeAcronyms[$project->project_type] ?? $project->project_type;
                                    @endphp
                                    <span class="inline-flex px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-wider {{ $typeColor }} border shadow-sm group-hover:shadow-md transition-all">
                                        {{ $typeAcronym }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <span class="inline-flex items-center px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-[10px] font-black tabular-nums tracking-wider text-black shadow-sm group-hover:border-slate-300 group-hover:shadow-md transition-all duration-200">
                                        <span class="text-slate-500 font-bold mr-1.5">ETB</span>
                                        {{ number_format($project->contract_budget) }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-center">
                                    <span class="inline-flex px-3 py-1.5 rounded-full bg-white border border-slate-200 text-slate-900 text-[10px] font-black tabular-nums tracking-tight shadow-sm justify-center">
                                        {{ $project->baseline_start_date ? $project->baseline_start_date->format('d-M-y') : '---' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-center">
                                    <span class="inline-flex px-3 py-1.5 rounded-full bg-white border border-slate-200 text-slate-900 text-[10px] font-black tabular-nums tracking-tight shadow-sm justify-center">
                                        {{ $project->baseline_finish_date ? $project->baseline_finish_date->format('d-M-y') : '---' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-center">
                                    <span class="inline-flex px-3 py-1.5 rounded-full bg-white border border-slate-200 text-slate-900 text-[10px] font-black tabular-nums tracking-tight shadow-sm justify-center">
                                        {{ $project->approved_eot ? $project->approved_eot->format('d-M-y') : '---' }}
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    @php
                                        $duration = '';
                                        if ($project->baseline_start_date && $project->baseline_finish_date) {
                                            $duration = abs($project->baseline_finish_date->diffInDays($project->baseline_start_date)) + 1;
                                        }
                                    @endphp
                                    <span class="inline-flex items-center justify-center px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-white/70 backdrop-blur-sm border border-slate-200 text-slate-700 shadow-sm">
                                        {{ $duration }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    @php
                                        $revisedBudget = $project->revised_budget_amount ?? 0;
                                        $contractBudget = $project->contract_budget ?? 0;
                                        $signedBudgetVariance = $revisedBudget - $contractBudget;
                                        $budgetPerformance = $signedBudgetVariance > 0 ? 'AB' : ($signedBudgetVariance < 0 ? 'BB' : 'OB');

                                        $costVariance = ($project->total_allowable_cost ?? 0) - ($project->cost_at_completion ?? 0);
                                        $costPerformance = $costVariance < 0 ? 'AAC' : ($costVariance > 0 ? 'BAC' : 'WAC');

                                        if (!$project->actual_start_date) {
                                            $scheduleStatus = 'NS';
                                        } elseif ($project->baseline_start_date && $project->baseline_finish_date) {
                                            $baselineDuration = abs($project->baseline_finish_date->diffInDays($project->baseline_start_date));
                                            $actualFinish = $project->actual_finish_date ?: \Carbon\Carbon::today();
                                            $actualDuration = abs($actualFinish->diffInDays($project->actual_start_date));
                                            $sv2 = $actualDuration - $baselineDuration;
                                            if ($sv2 > 0) {
                                                $scheduleStatus = 'BS';
                                            } elseif ($sv2 < 0) {
                                                $scheduleStatus = 'AS';
                                            } else {
                                                $scheduleStatus = 'OS';
                                            }
                                        } else {
                                            $scheduleStatus = 'OS';
                                        }
                                    @endphp
                                    <span class="inline-flex px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-wider {{ $signedBudgetVariance > 0 ? 'bg-rose-50 text-rose-600 border-rose-200' : ($signedBudgetVariance < 0 ? 'bg-emerald-50 text-emerald-600 border-emerald-200' : 'bg-slate-100 text-slate-900 border-slate-200') }} border shadow-sm group-hover:shadow-md transition-all">
                                        {{ $budgetPerformance }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-wider {{ $costVariance < 0 ? 'bg-rose-50 text-rose-600 border-rose-200' : ($costVariance > 0 ? 'bg-emerald-50 text-emerald-600 border-emerald-200' : 'bg-slate-100 text-slate-900 border-slate-200') }} border shadow-sm group-hover:shadow-md transition-all">
                                        {{ $costPerformance }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-wider {{ $scheduleStatus === 'BS' ? 'bg-rose-50 text-rose-600 border-rose-200' : ($scheduleStatus === 'AS' ? 'bg-emerald-50 text-emerald-600 border-emerald-200' : ($scheduleStatus === 'NS' ? 'bg-slate-100 text-slate-500 border-slate-200' : 'bg-[#00ADC5]/10 text-[#00ADC5] border-[#00ADC5]/20')) }} border shadow-sm group-hover:shadow-md transition-all">
                                        {{ $scheduleStatus }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    @php
                                        $statusAcronyms = [
                                            'in progress' => 'IP',
                                            'completed' => 'C',
                                            'suspended' => 'S',
                                        ];
                                        $statusAcronym = $statusAcronyms[$project->status] ?? $project->status;
                                    @endphp
                                    <span class="inline-flex px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-wider border {{ $project->status === 'in progress' ? 'bg-yellow-50 text-yellow-600 border-yellow-200' : ($project->status === 'completed' ? 'bg-emerald-50 text-emerald-600 border-emerald-200' : 'bg-rose-50 text-rose-600 border-rose-200') }}">
                                        {{ $statusAcronym }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <button onclick="openViewModal({{ $project->id }}, '{{ $project->status }}')"
                                            class="w-8 h-8 rounded-lg bg-white border border-slate-100 flex items-center justify-center text-slate-400 hover:bg-[#00ADC5] hover:text-white hover:border-[#00ADC5] transition-all duration-200"
                                            title="View">
                                            <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                                        </button>
                                        @can('update', $project)
                                        <button onclick="openEditModal({{ $project->id }})"
                                            class="w-8 h-8 rounded-lg bg-white border border-slate-100 flex items-center justify-center text-slate-400 hover:bg-amber-500 hover:text-white hover:border-amber-500 transition-all duration-200"
                                            title="Edit">
                                            <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                        </button>
                                        @endcan
                                        @can('delete', $project)
                                            <form action="{{ route('admin.projects.destroy', $project->id) }}" method="POST" class="inline"
                                                onsubmit="return confirm('Are you sure you want to delete this project? This action cannot be undone.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="w-8 h-8 rounded-lg bg-white border border-slate-100 flex items-center justify-center text-slate-400 hover:bg-rose-500 hover:text-white hover:border-rose-500 transition-all duration-200"
                                                    title="Delete">
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="px-6 py-16 text-center">
                                    <div class="flex flex-col items-center gap-4">
                                        <div class="w-16 h-16 rounded-2xl bg-slate-50 flex items-center justify-center text-slate-200">
                                            <i data-lucide="database" class="w-8 h-8"></i>
                                        </div>
                                        <div class="space-y-1">
                                            <h3 class="text-lg font-black text-slate-900">Operational Vacancy</h3>
                                            <p class="text-[9px] uppercase font-black tracking-widest text-slate-400">No project nodes discovered in the current registry subset.</p>
                                        </div>
                                        @if(auth()->user()->isAdmin() || auth()->user()->isSuperadmin())
                                        <a href="{{ route('admin.projects.create') }}"
                                            class="px-5 py-2 bg-slate-900 text-white rounded-lg font-black text-[9px] uppercase tracking-widest shadow-lg shadow-slate-900/10 hover:scale-105 active:scale-95 transition-all">
                                            Initialize First Protocol
                                        </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Footer -->
            <div class="p-6 border-t border-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-slate-50/30">
                <div class="flex items-center gap-2">
                    <div class="flex items-center gap-1.5 px-3 h-10 bg-white border border-slate-100 rounded-xl">
                        <span class="text-[9px] font-black text-slate-900 tracking-widest">{{ $projects->firstItem() ?: 0 }}</span>
                        <span class="text-[9px] font-bold text-slate-300 uppercase tracking-widest">to</span>
                        <span class="text-[9px] font-black text-slate-400 tracking-widest">{{ $projects->lastItem() ?: 0 }}</span>
                        <span class="text-[9px] font-bold text-slate-300 uppercase tracking-widest">of</span>
                        <span class="text-[9px] font-black text-slate-400 tracking-widest">{{ $projects->total() }}</span>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    {{ $projects->links() }}
                </div>
            </div>
        </div>
    </div>

    <!-- View Modal -->
    <div id="viewModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
            <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm transition-opacity" onclick="closeModal()"></div>
            <div id="viewModalCard" class="relative bg-white rounded-2xl shadow-2xl max-w-3xl w-full max-h-[90vh] flex flex-col border border-slate-200">
                <div class="sticky top-0 bg-gradient-to-b from-[#00515f] to-black border-b border-[#00515f] px-6 py-3 flex items-center justify-between rounded-t-2xl z-10 flex-shrink-0">
                    <h3 class="text-base font-black text-white">Project Details</h3>
                    <button onclick="closeModal()" class="w-8 h-8 rounded-lg bg-white/10 flex items-center justify-center text-white/80 hover:bg-white/20 transition-colors">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
                <div id="viewModalContent" class="p-6 overflow-y-auto flex-1">
                    <div class="flex items-center justify-center py-12">
                        <div class="w-8 h-8 border-2 border-[#00ADC5] border-t-transparent rounded-full animate-spin"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div id="editModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
            <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm transition-opacity" onclick="closeEditModal()"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col">
                <div class="sticky top-0 bg-gradient-to-b from-[#00515f] to-black border-b border-[#00515f] px-6 py-3 flex items-center justify-between rounded-t-2xl z-10 flex-shrink-0">
                    <h3 class="text-base font-black text-white">Edit Project</h3>
                    <button onclick="closeEditModal()" class="w-8 h-8 rounded-lg bg-white/10 flex items-center justify-center text-white/80 hover:bg-white/20 transition-colors">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
                <div id="editModalContent" class="p-6 overflow-y-auto flex-1">
                    <div class="flex items-center justify-center py-12">
                        <div class="w-8 h-8 border-2 border-[#00ADC5] border-t-transparent rounded-full animate-spin"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Modal -->
    <div id="createModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
            <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm transition-opacity" onclick="closeCreateModal()"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col">
                <div class="sticky top-0 bg-gradient-to-b from-[#00515f] to-black border-b border-[#00515f] px-6 py-3 flex items-center justify-between rounded-t-2xl z-10 flex-shrink-0">
                    <h3 class="text-base font-black text-white">New Project</h3>
                    <button onclick="closeCreateModal()" class="w-8 h-8 rounded-lg bg-white/10 flex items-center justify-center text-white/80 hover:bg-white/20 transition-colors">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
                <div id="createModalContent" class="p-6 overflow-y-auto flex-1">
                    <div class="flex items-center justify-center py-12">
                        <div class="w-8 h-8 border-2 border-[#00ADC5] border-t-transparent rounded-full animate-spin"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Import Projects Modal -->
    <div id="projectImportModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
        <div class="flex min-h-screen items-center justify-center px-4 py-6">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeProjectImportModal()"></div>
            <div class="relative flex max-h-[92vh] w-full max-w-6xl flex-col rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex flex-shrink-0 items-center justify-between rounded-t-2xl border-b border-[#00515f] bg-gradient-to-b from-[#00515f] to-black px-6 py-4">
                    <div class="flex items-center gap-3">
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#00ADC5]/20 text-[#00ADC5]">
                            <i data-lucide="file-spreadsheet" class="h-4 w-4"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-white">Import Projects from Excel</h3>
                            <p class="mt-0.5 text-[8px] font-black uppercase tracking-widest text-cyan-100">Template, validation and batch import</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeProjectImportModal()" class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/10 text-white/80 hover:bg-white/20">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto p-5">
                    <div class="grid gap-4 lg:grid-cols-2">
                        <section class="rounded-xl border border-cyan-100 bg-cyan-50/30 p-4">
                            <div class="mb-3 flex items-center gap-2">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-[#00515f] text-[10px] font-black text-white">A</span>
                                <h4 class="text-sm font-black text-slate-900">Download Excel Template</h4>
                            </div>
                            <p class="mb-3 text-xs font-semibold leading-5 text-slate-600">Download the official Excel template, enter your project information, and upload the completed file to import multiple projects.</p>
                            <a href="{{ route('admin.projects.import.template') }}"
                                class="inline-flex items-center gap-2 rounded-lg bg-[#00515f] px-4 py-2 text-[9px] font-black uppercase tracking-widest text-white shadow-sm transition hover:bg-[#00ADC5]">
                                <i data-lucide="download" class="h-3.5 w-3.5"></i>Download Excel Template
                            </a>
                            <p class="mt-2 text-[9px] font-bold text-slate-400">Supported: .xlsx and .xls · Mandatory fields are highlighted in the template.</p>
                        </section>

                        <section class="rounded-xl border border-slate-200 p-4">
                            <div class="mb-3 flex items-center gap-2">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-[#00ADC5] text-[10px] font-black text-white">B</span>
                                <h4 class="text-sm font-black text-slate-900">Upload Excel File</h4>
                            </div>
                            <div id="projectImportDropzone"
                                class="flex min-h-28 cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 px-4 py-5 text-center transition hover:border-cyan-300 hover:bg-cyan-50/40"
                                ondragover="handleProjectImportDragOver(event)" ondragleave="handleProjectImportDragLeave(event)" ondrop="handleProjectImportDrop(event)">
                                <i data-lucide="upload-cloud" class="mb-2 h-7 w-7 text-[#00ADC5]"></i>
                                <p class="text-xs font-black text-slate-700">Drag and drop the completed workbook</p>
                                <button type="button" onclick="document.getElementById('projectImportFile').click()" class="mt-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-[9px] font-black uppercase tracking-widest text-[#00515f]">Browse files</button>
                                <input id="projectImportFile" type="file" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" class="hidden" onchange="handleProjectImportFile(this.files[0])">
                            </div>
                            <div id="projectImportFileDetails" class="mt-3 hidden items-center justify-between rounded-lg border border-slate-200 bg-white px-3 py-2">
                                <div class="min-w-0">
                                    <p id="projectImportFilename" class="truncate text-xs font-black text-slate-700"></p>
                                    <p id="projectImportFilesize" class="text-[9px] font-bold text-slate-400"></p>
                                </div>
                                <button type="button" onclick="clearProjectImportFile()" class="ml-3 flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Remove file">
                                    <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                </button>
                            </div>
                            <div id="projectImportLoading" class="mt-3 hidden items-center gap-2 text-xs font-black text-[#00515f]">
                                <span class="h-4 w-4 animate-spin rounded-full border-2 border-[#00ADC5] border-t-transparent"></span>
                                Processing workbook...
                            </div>
                            <p id="projectImportError" class="mt-3 hidden rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-bold text-rose-700"></p>
                        </section>
                    </div>

                    <section id="projectImportPreviewSection" class="mt-4 hidden rounded-xl border border-slate-200 p-4">
                        <div class="mb-3 flex items-center gap-2">
                            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-slate-900 text-[10px] font-black text-white">C</span>
                            <h4 class="text-sm font-black text-slate-900">Preview and Import</h4>
                        </div>
                        <div class="grid grid-cols-2 gap-2 md:grid-cols-5">
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3"><p class="text-[8px] font-black uppercase tracking-widest text-slate-400">Total</p><p id="importCountTotal" class="mt-1 text-xl font-black text-slate-900">0</p></div>
                            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3"><p class="text-[8px] font-black uppercase tracking-widest text-emerald-600">Valid</p><p id="importCountValid" class="mt-1 text-xl font-black text-emerald-700">0</p></div>
                            <div class="rounded-lg border border-rose-200 bg-rose-50 p-3"><p class="text-[8px] font-black uppercase tracking-widest text-rose-600">Invalid</p><p id="importCountInvalid" class="mt-1 text-xl font-black text-rose-700">0</p></div>
                            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3"><p class="text-[8px] font-black uppercase tracking-widest text-amber-600">Duplicate</p><p id="importCountDuplicate" class="mt-1 text-xl font-black text-amber-700">0</p></div>
                            <div class="rounded-lg border border-sky-200 bg-sky-50 p-3"><p class="text-[8px] font-black uppercase tracking-widest text-sky-600">Warning</p><p id="importCountWarning" class="mt-1 text-xl font-black text-sky-700">0</p></div>
                        </div>
                        <div class="mt-3 overflow-x-auto rounded-lg border border-slate-200">
                            <table class="min-w-full text-left">
                                <thead class="bg-slate-50">
                                    <tr class="text-[8px] font-black uppercase tracking-widest text-slate-400">
                                        <th class="px-3 py-2">Excel Row</th><th class="px-3 py-2">Project Code</th><th class="px-3 py-2">Project Name</th>
                                        <th class="px-3 py-2">Business Unit</th><th class="px-3 py-2">Sector</th><th class="px-3 py-2">Project Sector</th>
                                        <th class="px-3 py-2">Start</th><th class="px-3 py-2">Finish</th><th class="px-3 py-2">Budget</th>
                                        <th class="px-3 py-2">Status</th><th class="px-3 py-2">Details</th>
                                    </tr>
                                </thead>
                                <tbody id="projectImportPreviewBody" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                        <div class="mt-3 flex items-center justify-between">
                            <p id="projectImportPreviewPage" class="text-[9px] font-bold text-slate-400"></p>
                            <div class="flex gap-2">
                                <button type="button" id="projectImportPrevPage" onclick="changeProjectImportPage(-1)" class="rounded-lg border border-slate-200 px-3 py-1.5 text-[9px] font-black text-slate-600">Previous</button>
                                <button type="button" id="projectImportNextPage" onclick="changeProjectImportPage(1)" class="rounded-lg border border-slate-200 px-3 py-1.5 text-[9px] font-black text-slate-600">Next</button>
                            </div>
                        </div>
                    </section>

                    <section id="projectImportResultSection" class="mt-4 hidden rounded-xl border border-emerald-200 bg-emerald-50/40 p-4">
                        <h4 class="text-sm font-black text-emerald-800">Import completed</h4>
                        <div id="projectImportResultCounts" class="mt-2 grid grid-cols-3 gap-2"></div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <a href="{{ route('admin.projects.index') }}" class="rounded-lg bg-[#00515f] px-4 py-2 text-[9px] font-black uppercase tracking-widest text-white">View Imported Projects</a>
                            <a id="projectImportErrorReport" href="#" class="hidden rounded-lg border border-slate-200 bg-white px-4 py-2 text-[9px] font-black uppercase tracking-widest text-slate-700">Download Error Report</a>
                            <button type="button" onclick="resetProjectImportModal()" class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-[9px] font-black uppercase tracking-widest text-slate-700">Import Another File</button>
                        </div>
                    </section>
                </div>

                <div class="flex flex-shrink-0 justify-end gap-2 rounded-b-2xl border-t border-slate-100 px-5 py-3">
                    <button type="button" onclick="closeProjectImportModal()" class="rounded-lg border border-slate-200 px-4 py-2 text-[9px] font-black uppercase tracking-widest text-slate-600">Close</button>
                    <button type="button" id="projectImportSubmit" onclick="submitProjectImport()" disabled class="rounded-lg bg-[#00ADC5] px-5 py-2 text-[9px] font-black uppercase tracking-widest text-white shadow-sm disabled:cursor-not-allowed disabled:bg-slate-300">Import Projects</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Acronyms Modal -->
    <div id="acronymModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" onclick="closeAcronymModal()"></div>
            <div class="relative bg-white rounded-3xl shadow-2xl max-w-2xl w-full max-h-[90vh] flex flex-col border border-slate-100">
                <div class="sticky top-0 bg-gradient-to-b from-[#00515f] to-black border-b border-[#00515f] px-6 py-4 flex items-center justify-between rounded-t-3xl z-10 flex-shrink-0">
                    <div class="flex items-center gap-2">
                        <div class="w-9 h-9 rounded-xl bg-[#00ADC5]/20 flex items-center justify-center text-[#00ADC5] shadow-lg shadow-[#00ADC5]/20">
                            <i data-lucide="alert-circle" class="w-4 h-4"></i>
                        </div>
                        <h3 class="text-base font-black text-white tracking-tight font-outfit leading-none">
                            Performance <span class="font-black text-white">Acronyms</span>
                        </h3>
                    </div>
                    <button onclick="closeAcronymModal()" class="w-8 h-8 rounded-lg bg-white/10 flex items-center justify-center text-white/80 hover:bg-white/20 transition-colors">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
                <div id="acronymModalContent" class="p-6 overflow-y-auto flex-1 space-y-4">
                    <!-- Budget Section -->
                    <div class="space-y-2">
                        <div class="flex items-center gap-2 px-2 py-1 rounded-lg bg-slate-50 border border-slate-100">
                            <i data-lucide="banknote" class="w-3 h-3 text-[#00515f]"></i>
                            <span class="text-xs font-black text-slate-900 uppercase tracking-widest">Budget Performance</span>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-emerald-700">OB</span>
                                    <span class="text-[8px] font-bold text-emerald-500 uppercase tracking-tighter">Good</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">On Contract Budget</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Revised budget is exactly equal to the contract budget — no variance.</p>
                            </div>
                            <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-emerald-700">BB</span>
                                    <span class="text-[8px] font-bold text-emerald-500 uppercase tracking-tighter">Favorable</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Below Contract Budget</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Revised budget is below the contract budget — cost savings realized.</p>
                            </div>
                            <div class="bg-rose-50 border border-rose-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-rose-700">AB</span>
                                    <span class="text-[8px] font-bold text-rose-500 uppercase tracking-tighter">Adverse</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Above Contract Budget</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Revised budget exceeds the contract budget — cost overrun.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Cost Section -->
                    <div class="space-y-2">
                        <div class="flex items-center gap-2 px-2 py-1 rounded-lg bg-slate-50 border border-slate-100">
                            <i data-lucide="pound-sterling" class="w-3 h-3 text-[#00515f]"></i>
                            <span class="text-xs font-black text-slate-900 uppercase tracking-widest">Cost Performance</span>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-emerald-700">WAC</span>
                                    <span class="text-[8px] font-bold text-emerald-500 uppercase tracking-tighter">Good</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Within Allowable Cost</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Actual cost is within the allowable cost limit.</p>
                            </div>
                            <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-emerald-700">BAC</span>
                                    <span class="text-[8px] font-bold text-emerald-500 uppercase tracking-tighter">Favorable</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Below Allowable Cost</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Actual cost is below the allowable cost limit — favorable variance.</p>
                            </div>
                            <div class="bg-rose-50 border border-rose-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-rose-700">AAC</span>
                                    <span class="text-[8px] font-bold text-rose-500 uppercase tracking-tighter">Adverse</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Above Allowable Cost</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Actual cost exceeds the allowable cost limit — unfavorable variance.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Schedule Section -->
                    <div class="space-y-2">
                        <div class="flex items-center gap-2 px-2 py-1 rounded-lg bg-slate-50 border border-slate-100">
                            <i data-lucide="clock" class="w-3 h-3 text-[#00515f]"></i>
                            <span class="text-xs font-black text-slate-900 uppercase tracking-widest">Schedule Performance</span>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div class="bg-rose-50 border border-rose-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-rose-700">BS</span>
                                    <span class="text-[8px] font-bold text-rose-500 uppercase tracking-tighter">Late</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Behind Schedule</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Actual finish date extends beyond the baseline finish date.</p>
                            </div>
                            <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-emerald-700">AS</span>
                                    <span class="text-[8px] font-bold text-emerald-500 uppercase tracking-tighter">Early</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Ahead of Schedule</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Actual finish date is before the baseline finish date.</p>
                            </div>
                            <div class="bg-[#00ADC5]/10 border border-[#00ADC5]/20 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-[#00515f]">OS</span>
                                    <span class="text-[8px] font-bold text-[#00ADC5] uppercase tracking-tighter">On Time</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">On Schedule</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Actual finish date matches the baseline finish date.</p>
                            </div>
                        <div class="bg-slate-100 border border-slate-200 rounded-xl p-3">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-black text-slate-500">NS</span>
                                <span class="text-[8px] font-bold text-slate-400 uppercase tracking-tighter">Pending</span>
                            </div>
                            <p class="text-[9px] font-bold text-slate-700 mb-1">Not Started</p>
                            <p class="text-[8px] font-black text-slate-400 leading-relaxed">Project has not yet started — no actual start date recorded.</p>
                        </div>
                        </div>
                    </div>

                    <!-- Project Type Section -->
                    <div class="space-y-2">
                        <div class="flex items-center gap-2 px-2 py-1 rounded-lg bg-slate-50 border border-slate-100">
                            <i data-lucide="building-2" class="w-3 h-3 text-[#00515f]"></i>
                            <span class="text-xs font-black text-slate-900 uppercase tracking-widest">Project Type</span>
                        </div>
                        <div class="grid grid-cols-4 gap-2">
                            <div class="bg-cyan-50 border border-cyan-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-cyan-700">B</span>
                                    <span class="text-[8px] font-bold text-cyan-500 uppercase tracking-tighter">Building</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Building</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Building construction projects.</p>
                            </div>
                            <div class="bg-violet-50 border border-violet-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-violet-700">FO</span>
                                    <span class="text-[8px] font-bold text-violet-500 uppercase tracking-tighter">Fit-Out</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Fit-Out</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Interior fit-out projects.</p>
                            </div>
                            <div class="bg-amber-50 border border-amber-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-amber-700">I</span>
                                    <span class="text-[8px] font-bold text-amber-500 uppercase tracking-tighter">Infrastructure</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Infrastructure</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Infrastructure development projects.</p>
                            </div>
                            <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-emerald-700">W&E</span>
                                    <span class="text-[8px] font-bold text-emerald-500 uppercase tracking-tighter">Water &amp; Energy</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Water &amp; Energy</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Water supply and energy projects.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Project Status Section -->
                    <div class="space-y-2">
                        <div class="flex items-center gap-2 px-2 py-1 rounded-lg bg-slate-50 border border-slate-100">
                            <i data-lucide="activity" class="w-3 h-3 text-[#00515f]"></i>
                            <span class="text-xs font-black text-slate-900 uppercase tracking-widest">Project Status</span>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <div class="bg-yellow-50 border border-yellow-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-yellow-700">IP</span>
                                    <span class="text-[8px] font-bold text-yellow-500 uppercase tracking-tighter">In Progress</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">In Progress</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Project is currently active and ongoing.</p>
                            </div>
                            <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-emerald-700">C</span>
                                    <span class="text-[8px] font-bold text-emerald-500 uppercase tracking-tighter">Completed</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Completed</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Project has been completed.</p>
                            </div>
                            <div class="bg-rose-50 border border-rose-100 rounded-xl p-3">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-black text-rose-700">S</span>
                                    <span class="text-[8px] font-bold text-rose-500 uppercase tracking-tighter">Suspended</span>
                                </div>
                                <p class="text-[9px] font-bold text-slate-700 mb-1">Suspended</p>
                                <p class="text-[8px] font-black text-slate-400 leading-relaxed">Project is currently suspended.</p>
                            </div>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-100 text-center">
                        <button onclick="closeAcronymModal()"
                            class="w-full px-5 py-2 bg-[#00ADC5] text-white rounded-xl font-black text-[9px] uppercase tracking-widest hover:bg-[#00ADC5]/90 transition-all shadow-lg shadow-cyan-500/20">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let projectImportBatchId = null;
        let projectImportRecords = [];
        let projectImportPage = 1;
        const projectImportPageSize = 10;

        function openProjectImportModal() {
            document.getElementById('projectImportModal').classList.remove('hidden');
            if (window.lucide) lucide.createIcons();
        }

        function closeProjectImportModal() {
            document.getElementById('projectImportModal').classList.add('hidden');
        }

        function handleProjectImportDragOver(event) {
            event.preventDefault();
            event.currentTarget.classList.add('border-[#00ADC5]', 'bg-cyan-50');
        }

        function handleProjectImportDragLeave(event) {
            event.preventDefault();
            event.currentTarget.classList.remove('border-[#00ADC5]', 'bg-cyan-50');
        }

        function handleProjectImportDrop(event) {
            event.preventDefault();
            event.currentTarget.classList.remove('border-[#00ADC5]', 'bg-cyan-50');
            if (event.dataTransfer.files.length) handleProjectImportFile(event.dataTransfer.files[0]);
        }

        function clearProjectImportFile() {
            projectImportBatchId = null;
            projectImportRecords = [];
            projectImportPage = 1;
            document.getElementById('projectImportFile').value = '';
            document.getElementById('projectImportFileDetails').classList.add('hidden');
            document.getElementById('projectImportFileDetails').classList.remove('flex');
            document.getElementById('projectImportPreviewSection').classList.add('hidden');
            document.getElementById('projectImportResultSection').classList.add('hidden');
            document.getElementById('projectImportError').classList.add('hidden');
            document.getElementById('projectImportSubmit').disabled = true;
        }

        function resetProjectImportModal() {
            clearProjectImportFile();
        }

        async function handleProjectImportFile(file) {
            if (!file) return;
            const extension = file.name.split('.').pop()?.toLowerCase();
            if (!['xlsx', 'xls'].includes(extension)) {
                document.getElementById('projectImportError').textContent = 'Unsupported file format. Please upload an .xlsx or .xls file.';
                document.getElementById('projectImportError').classList.remove('hidden');
                return;
            }
            if (file.size > 20 * 1024 * 1024) {
                document.getElementById('projectImportError').textContent = 'The file exceeds the 20 MB maximum upload size.';
                document.getElementById('projectImportError').classList.remove('hidden');
                return;
            }

            document.getElementById('projectImportError').classList.add('hidden');
            document.getElementById('projectImportFileDetails').classList.remove('hidden');
            document.getElementById('projectImportFileDetails').classList.add('flex');
            document.getElementById('projectImportFilename').textContent = file.name;
            document.getElementById('projectImportFilesize').textContent = `${(file.size / 1024).toFixed(1)} KB`;
            document.getElementById('projectImportLoading').classList.remove('hidden');
            document.getElementById('projectImportLoading').classList.add('flex');
            document.getElementById('projectImportSubmit').disabled = true;
            document.getElementById('projectImportPreviewSection').classList.add('hidden');

            const formData = new FormData();
            formData.append('file', file);
            try {
                const response = await fetch('{{ route('admin.projects.import.preview') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: formData
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'The workbook could not be processed.');

                projectImportBatchId = data.batch_id;
                projectImportRecords = data.records || [];
                projectImportPage = 1;
                document.getElementById('importCountTotal').textContent = data.counts.total;
                document.getElementById('importCountValid').textContent = data.counts.valid;
                document.getElementById('importCountInvalid').textContent = data.counts.invalid;
                document.getElementById('importCountDuplicate').textContent = data.counts.duplicate;
                document.getElementById('importCountWarning').textContent = data.counts.warning;
                document.getElementById('projectImportPreviewSection').classList.remove('hidden');
                document.getElementById('projectImportSubmit').disabled = !(data.counts.invalid === 0 && (data.counts.valid + data.counts.warning) > 0);
                renderProjectImportPage();
            } catch (error) {
                document.getElementById('projectImportError').textContent = error.message;
                document.getElementById('projectImportError').classList.remove('hidden');
            } finally {
                document.getElementById('projectImportLoading').classList.add('hidden');
                document.getElementById('projectImportLoading').classList.remove('flex');
            }
        }

        function renderProjectImportPage() {
            const body = document.getElementById('projectImportPreviewBody');
            const totalPages = Math.max(1, Math.ceil(projectImportRecords.length / projectImportPageSize));
            projectImportPage = Math.min(projectImportPage, totalPages);
            const start = (projectImportPage - 1) * projectImportPageSize;
            const pageRecords = projectImportRecords.slice(start, start + projectImportPageSize);
            body.innerHTML = pageRecords.map(record => {
                const statusClasses = {
                    Valid: 'border-emerald-200 bg-emerald-50 text-emerald-700',
                    Invalid: 'border-rose-200 bg-rose-50 text-rose-700',
                    Duplicate: 'border-amber-200 bg-amber-50 text-amber-700',
                    Warning: 'border-sky-200 bg-sky-50 text-sky-700',
                };
                const details = [...(record.errors || []), ...(record.warnings || [])].join(' ') || 'No issues';
                return `<tr class="text-[10px] font-bold text-slate-700">
                    <td class="px-3 py-2">${record.excel_row}</td><td class="px-3 py-2">${escapeProjectImportHtml(record.project_code)}</td>
                    <td class="max-w-48 px-3 py-2">${escapeProjectImportHtml(record.project_name)}</td>
                    <td class="px-3 py-2">${escapeProjectImportHtml(record.business_unit)}</td><td class="px-3 py-2">${escapeProjectImportHtml(record.sector)}</td>
                    <td class="px-3 py-2">${escapeProjectImportHtml(record.project_type)}</td><td class="px-3 py-2">${record.baseline_start_date || '—'}</td>
                    <td class="px-3 py-2">${record.baseline_finish_date || '—'}</td><td class="px-3 py-2">${record.contract_budget ?? '—'}</td>
                    <td class="px-3 py-2"><span class="inline-flex rounded-full border px-2 py-1 text-[8px] font-black uppercase ${statusClasses[record.status] || ''}">${record.status}</span></td>
                    <td class="min-w-48 px-3 py-2 text-[9px]">${escapeProjectImportHtml(details)}</td>
                </tr>`;
            }).join('');
            document.getElementById('projectImportPreviewPage').textContent = `Page ${projectImportPage} of ${totalPages} · ${projectImportRecords.length} records`;
            document.getElementById('projectImportPrevPage').disabled = projectImportPage <= 1;
            document.getElementById('projectImportNextPage').disabled = projectImportPage >= totalPages;
        }

        function changeProjectImportPage(delta) {
            projectImportPage += delta;
            renderProjectImportPage();
        }

        function escapeProjectImportHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character]);
        }

        async function submitProjectImport() {
            if (!projectImportBatchId) return;
            const submit = document.getElementById('projectImportSubmit');
            submit.disabled = true;
            submit.textContent = 'Importing...';
            try {
                const response = await fetch('{{ route('admin.projects.import.store') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ batch_id: projectImportBatchId })
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'The import could not be completed.');

                document.getElementById('projectImportPreviewSection').classList.add('hidden');
                document.getElementById('projectImportResultSection').classList.remove('hidden');
                document.getElementById('projectImportResultCounts').innerHTML =
                    `<div class="rounded-lg border border-slate-200 bg-white p-3"><p class="text-[8px] font-black uppercase text-slate-400">Processed</p><p class="text-lg font-black text-slate-900">${data.total}</p></div>` +
                    `<div class="rounded-lg border border-emerald-200 bg-white p-3"><p class="text-[8px] font-black uppercase text-emerald-600">Imported</p><p class="text-lg font-black text-emerald-700">${data.successful}</p></div>` +
                    `<div class="rounded-lg border border-amber-200 bg-white p-3"><p class="text-[8px] font-black uppercase text-amber-600">Skipped</p><p class="text-lg font-black text-amber-700">${data.skipped}</p></div>`;
                if (data.skipped > 0) {
                    const errorLink = document.getElementById('projectImportErrorReport');
                    errorLink.href = `/admin/projects/import/${projectImportBatchId}/errors`;
                    errorLink.classList.remove('hidden');
                }
            } catch (error) {
                document.getElementById('projectImportError').textContent = error.message;
                document.getElementById('projectImportError').classList.remove('hidden');
            } finally {
                submit.textContent = 'Import Projects';
            }
        }

        function openAcronymModal() {
            document.getElementById('acronymModal').classList.remove('hidden');
        }

        function closeAcronymModal() {
            document.getElementById('acronymModal').classList.add('hidden');
        }

        function openViewModal(id, status) {
            const modalCard = document.getElementById('viewModalCard');
            if (modalCard) {
                modalCard.classList.remove('bg-white', 'bg-gradient-to-br', 'from-yellow-50', 'to-amber-50', 'from-emerald-50', 'to-green-50', 'from-rose-50', 'to-red-50', 'border-yellow-200', 'border-emerald-200', 'border-rose-200', 'border-slate-200');
                if (status === 'in progress') {
                    modalCard.classList.add('bg-gradient-to-br', 'from-yellow-50', 'to-amber-50', 'border-yellow-200');
                } else if (status === 'completed') {
                    modalCard.classList.add('bg-gradient-to-br', 'from-emerald-50', 'to-green-50', 'border-emerald-200');
                } else if (status === 'suspended') {
                    modalCard.classList.add('bg-gradient-to-br', 'from-rose-50', 'to-red-50', 'border-rose-200');
                } else {
                    modalCard.classList.add('bg-white', 'border-slate-200');
                }
            }

            fetch(`/admin/projects/${id}?partial=1`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('viewModalContent').innerHTML = html;
                    document.getElementById('viewModal').classList.remove('hidden');
                    if (window.lucide) lucide.createIcons();
                });
        }

        function closeModal() {
            const modalCard = document.getElementById('viewModalCard');
            if (modalCard) {
                modalCard.classList.remove('bg-gradient-to-br', 'from-yellow-50', 'to-amber-50', 'from-emerald-50', 'to-green-50', 'from-rose-50', 'to-red-50', 'border-yellow-200', 'border-emerald-200', 'border-rose-200');
                modalCard.classList.add('bg-white', 'border-slate-200');
            }
            document.getElementById('viewModal').classList.add('hidden');
        }

        function openEditModal(id) {
            fetch(`/admin/projects/${id}/edit?partial=1`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('editModalContent').innerHTML = html;
                    document.getElementById('editModal').classList.remove('hidden');
                    if (window.lucide) lucide.createIcons();
                });
        }

        // Modal HTML is fetched and inserted dynamically, so its inline scripts do
        // not run. Delegate these changes from the persistent modal container.
        document.getElementById('editModalContent').addEventListener('change', function (event) {
            const statusInput = event.target.closest('#projectStatusInput');
            if (statusInput && statusInput.value === 'in progress') {
                const actualFinishInput = this.querySelector('input[name="actual_finish_date"]');
                if (actualFinishInput) actualFinishInput.value = '';
            }

            const actualFinishInput = event.target.closest('input[name="actual_finish_date"]');
            if (actualFinishInput && actualFinishInput.value) {
                const statusSelect = this.querySelector('#projectStatusInput');
                if (statusSelect) statusSelect.value = 'completed';
            }
        });

        function closeEditModal() {
            document.getElementById('editModal').classList.add('hidden');
        }

        function toggleProjectAdvancedFilters(button) {
            const panel = document.getElementById('projectAdvancedFilters');
            const isExpanded = button.getAttribute('aria-expanded') === 'true';
            button.setAttribute('aria-expanded', String(!isExpanded));
            panel.classList.toggle('hidden', isExpanded);
            button.querySelector('.project-filter-chevron')?.classList.toggle('rotate-180', !isExpanded);
        }

        function openCreateModal() {
            fetch(`/admin/projects/create?partial=1`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('createModalContent').innerHTML = html;
                    document.getElementById('createModal').classList.remove('hidden');
                    if (window.lucide) lucide.createIcons();
                });
        }

        function updateProjectSectorOptions(businessUnitSelect) {
            const sectorSelect = businessUnitSelect.closest('.grid').querySelector('select[name="sector_id"]');
            const selectedOption = businessUnitSelect.options[businessUnitSelect.selectedIndex];
            const sectors = selectedOption?.dataset.sectors ? JSON.parse(selectedOption.dataset.sectors) : [];
            sectorSelect.innerHTML = '<option value="">Select a Sector</option>';
            sectors.forEach(sector => {
                const option = document.createElement('option');
                option.value = sector.id;
                option.textContent = sector.name;
                sectorSelect.appendChild(option);
            });
        }

    function closeCreateModal() {
        document.getElementById('createModal').classList.add('hidden');
    }

    const requestedProjectId = new URLSearchParams(window.location.search).get('view_project');
    if (/^\d+$/.test(requestedProjectId || '')) {
        const requestedProjectStatus = new URLSearchParams(window.location.search).get('view_project_status') || '';
        openViewModal(Number(requestedProjectId), requestedProjectStatus);
    }

    document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
                closeEditModal();
                closeCreateModal();
                closeAcronymModal();
                closeProjectImportModal();
            }
        });
    </script>

    <style>
        .animate-fade-in {
            animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</x-app-layout>
