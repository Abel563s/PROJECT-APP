<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectPayment;
use App\Support\ExcelExport;
use App\Support\ProjectOrganizationFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectPaymentController extends Controller
{
    /**
     * Display a listing of projects for payment management.
     */
    public function index(Request $request)
    {
        $query = Project::query();
        ProjectOrganizationFilters::apply($query, $request, true);

        $status = $request->filled('status') ? $request->status : 'in progress';
        if ($status === 'in progress') {
            $query->where('status', 'in progress');
        } elseif ($status === 'completed') {
            $query->where('status', 'completed');
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('custom_id', 'like', "%{$search}%");
            });
        }

        $projects = $query->latest()->paginate(15)->withQueryString();

        return view('admin.projects.payments.index', array_merge(
            compact('projects'),
            ProjectOrganizationFilters::options($request)
        ));
    }

    /**
     * Manage payments for a specific project.
     */
    public function manage(Project $project)
    {
        $project->load('payments');

        $totalSubmitted = $project->payments->sum('submitted_amount');
        $totalCertified = $project->payments->sum('certified_amount');
        $totalPaid = $project->payments->sum('amount_paid');

        $contractValue = $project->revised_budget_amount ?? $project->total_project_value;

        return view('admin.projects.payments.manage', compact(
            'project',
            'totalSubmitted',
            'totalCertified',
            'totalPaid',
            'contractValue'
        ));
    }

    public function export(Project $project)
    {
        $payments = $project->payments()->with('creator')->orderByDesc('certificate_date')->get();
        $columns = [
            'project_code' => ['label' => 'Project Code'],
            'project_custom_id' => ['label' => 'Project ID'],
            'project_name' => ['label' => 'Project Name'],
        ] + ExcelExport::tableColumns('project_payments', ['id', 'project_id', 'created_by']) + [
            'status' => ['label' => 'Status'],
            'creator_name' => ['label' => 'Created By'],
        ];
        $rows = $payments->map(function (ProjectPayment $payment) use ($project) {
            return array_merge($payment->getAttributes(), [
                'project_code' => $project->project_code,
                'project_custom_id' => $project->custom_id,
                'project_name' => $project->project_name,
                'status' => $payment->status,
                'creator_name' => $payment->creator?->name,
            ]);
        });

        return ExcelExport::download('Project_Payments.xlsx', 'Payments', $columns, $rows);
    }

    /**
     * Show the form for creating a new payment (modal partial).
     */
    public function create(Project $project)
    {
        abort_unless(auth()->user()->canManageProject($project), 403);

        if (request()->has('partial')) {
            return view('admin.projects.payments.create-modal', compact('project'));
        }

        return view('admin.projects.payments.create', compact('project'));
    }

    /**
     * Store a newly created payment in storage.
     */
    public function store(Request $request, Project $project)
    {
        abort_unless($request->user()->canManageProject($project), 403);

        $validated = $request->validate([
            'certificate_number' => 'nullable|string',
            'submitted_amount' => 'nullable|numeric|min:0',
            'submitted_date' => 'nullable|date',
            'certified_amount' => 'nullable|numeric|min:0',
            'certified_date' => 'nullable|date',
            'amount_paid' => 'nullable|numeric|min:0',
            'payment_date' => 'nullable|date',
            'remarks' => 'nullable|string',
        ]);

        // Prevent payment exceeding contract value (optional logic, could be adjusted)
        $currentTotalPaid = $project->payments->sum('amount_paid');
        $newTotalPaid = $currentTotalPaid + (float) ($validated['amount_paid'] ?? 0);

        if ($newTotalPaid > $project->total_project_value && $project->total_project_value > 0) {
            return back()->with('error', 'Total payment cannot exceed contract value. Remaining balance: ' . number_format($project->total_project_value - $currentTotalPaid, 2));
        }

        DB::beginTransaction();
        try {
            $payment = new ProjectPayment($validated);
            $payment->project_id = $project->id;
            $payment->created_by = $request->user()->id;
            $payment->save();

            // Update project totals
            $project->total_certified = $project->payments()->sum('certified_amount');
            $project->total_paid = $project->payments()->sum('amount_paid');
            $project->save();

            DB::commit();

            return back()->with('success', 'Payment certificate added successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to save payment: ' . $e->getMessage());
        }
    }

    /**
     * Display the specified payment detail (for modal).
     */
    public function show(ProjectPayment $payment)
    {
        return response()->json($payment);
    }

    /**
     * Show the form for editing the specified payment (modal partial).
     */
    public function edit(ProjectPayment $payment)
    {
        $this->authorizePaymentMutation($payment);

        if (request()->has('partial')) {
            return view('admin.projects.payments.edit-modal', compact('payment'));
        }

        return view('admin.projects.payments.edit', compact('payment'));
    }

    /**
     * Update the specified payment in storage.
     */
    public function update(Request $request, ProjectPayment $payment)
    {
        $this->authorizePaymentMutation($payment);

        $validated = $request->validate([
            'certificate_number' => 'nullable|string',
            'submitted_amount' => 'nullable|numeric|min:0',
            'submitted_date' => 'nullable|date',
            'certified_amount' => 'nullable|numeric|min:0',
            'certified_date' => 'nullable|date',
            'amount_paid' => 'nullable|numeric|min:0',
            'payment_date' => 'nullable|date',
            'remarks' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $payment->update($validated);

            $project = $payment->project;
            $project->total_certified = $project->payments()->sum('certified_amount');
            $project->total_paid = $project->payments()->sum('amount_paid');
            $project->save();

            DB::commit();

            return back()->with('success', 'Payment certificate updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to update payment: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified payment from storage.
     */
    public function destroy(ProjectPayment $payment)
    {
        $this->authorizePaymentMutation($payment);

        DB::beginTransaction();
        try {
            $project = $payment->project;
            $payment->delete();

            $project->total_certified = $project->payments()->sum('certified_amount');
            $project->total_paid = $project->payments()->sum('amount_paid');
            $project->save();

            DB::commit();

            return back()->with('success', 'Payment certificate deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to delete payment: ' . $e->getMessage());
        }
    }

    private function authorizePaymentMutation(ProjectPayment $payment): void
    {
        $user = auth()->user();

        abort_unless(
            (($user->isAdmin() || $user->isSuperadmin()) && $user->canManageProject($payment->project))
            || ($user->isUser()
                && $user->canManageProject($payment->project)
                && (int) $payment->created_by === (int) $user->id),
            403
        );
    }
}
