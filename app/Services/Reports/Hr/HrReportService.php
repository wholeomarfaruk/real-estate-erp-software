<?php

namespace App\Services\Reports\Hr;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Payroll;
use App\Models\PayrollPayment;
use App\Models\SalaryStructure;
use App\Services\Reports\TableReportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class HrReportService extends TableReportService
{
    private const ALLOWANCES = [
        'house_rent' => 'House Rent', 'medical_allowance' => 'Medical', 'transport_allowance' => 'Transport',
        'mobile_allowance' => 'Mobile', 'food_allowance' => 'Food', 'other_allowance' => 'Other',
    ];

    protected function definitions(): array
    {
        return [
            'employee-list'      => ['build' => 'employeeList', 'filters' => ['department', 'employee_status']],
            'department-summary' => ['build' => 'departmentSummary'],
            'joining-exit'       => ['build' => 'joiningExit', 'filters' => ['department'], 'dates' => true, 'from' => 'year'],
            'salary-structure'   => ['build' => 'salaryStructure', 'filters' => ['department']],
            'salary-sheet'       => ['build' => 'salarySheet', 'filters' => ['department'], 'dates' => true],
            'payroll-summary'    => ['build' => 'payrollSummary', 'filters' => ['department'], 'dates' => true, 'from' => 'year'],
            'salary-payments'    => ['build' => 'salaryPayments', 'filters' => ['department'], 'dates' => true],
            'advance-register'   => ['build' => 'advanceRegister', 'filters' => ['department'], 'dates' => true, 'from' => 'year'],
        ];
    }

    protected function filterOptions(string $filter): array
    {
        return match ($filter) {
            'department'      => ['Department', Department::query()->orderBy('name')->pluck('name', 'id')->all()],
            'employee_status' => ['Status', ['active' => 'Active', 'inactive' => 'Inactive', 'resigned' => 'Resigned', 'terminated' => 'Terminated']],
        };
    }

    protected function employeeList(array $filters): array
    {
        $employees = $this->employees($filters)
            ->when($filters['employee_status'], fn (Builder $query, string $status) => $query->where('status', $status))
            ->with(['department:id,name', 'designation:id,name', 'workStation:id,name'])
            ->get();

        return $this->table($employees->map(fn (Employee $employee): array => [
            'employee_id' => $employee->employee_id,
            'name'        => $employee->name,
            'department'  => $employee->department?->name,
            'designation' => $employee->designation?->name,
            'station'     => $employee->workStation?->name,
            'phone'       => $employee->phone,
            'type'        => Str::headline((string) $employee->employment_type),
            'joined'      => $employee->joining_date?->format('d M Y'),
            'service'     => $this->serviceTime($employee),
            'status'      => Str::headline((string) $employee->status),
        ]), [
            'employee_id' => 'ID', 'name' => 'Name', 'department' => 'Department', 'designation' => 'Designation', 'station' => 'Work Station',
            'phone' => 'Phone', 'type' => 'Type', 'joined' => 'Joined', 'service' => 'Service Time', 'status' => 'Status',
        ]);
    }

    /** People and monthly salary per department. */
    protected function departmentSummary(array $filters): array
    {
        $employees = Employee::query()->with('department:id,name')->get();
        $structures = $this->currentStructures($employees->where('status', 'active')->pluck('id'));

        return $this->table($employees->groupBy(fn (Employee $employee): string => $employee->department?->name ?? 'No department')->sortKeys()
            ->map(function (Collection $people, string $department) use ($structures): array {
                $active = $people->where('status', 'active');

                return [
                    'department' => $department,
                    'active'     => $active->count(),
                    'left'       => $people->count() - $active->count(),
                    'no_salary'  => $active->reject(fn (Employee $employee): bool => $structures->has($employee->id))->count(),
                    'salary'     => (float) $active->sum(fn (Employee $employee): float => (float) ($structures->get($employee->id)?->gross_salary ?? 0)),
                ];
            }), ['department' => 'Department'], [
                'active' => 'Active', 'left' => 'Inactive / Left', 'no_salary' => 'Salary Not Set', 'salary' => 'Monthly Salary',
            ]);
    }

    /** Who joined and who left in the period. */
    protected function joiningExit(array $filters): array
    {
        $rows = collect();

        foreach (['joining_date' => 'Joined', 'exit_date' => 'Left'] as $column => $event) {
            $rows = $rows->concat($this->employees($filters)->with(['department:id,name', 'designation:id,name'])
                ->whereDate($column, '>=', $filters['from']->toDateString())->whereDate($column, '<=', $filters['to']->toDateString())
                ->get()->map(fn (Employee $employee): array => [
                    'sort'        => $employee->{$column}->toDateString(),
                    'date'        => $employee->{$column}->format('d M Y'),
                    'event'       => $event,
                    'employee_id' => $employee->employee_id,
                    'name'        => $employee->name,
                    'department'  => $employee->department?->name,
                    'designation' => $employee->designation?->name,
                    'service'     => $event === 'Left' ? $this->serviceTime($employee) : null,
                ]));
        }

        return $this->table($rows->sortBy('sort'), [
            'date' => 'Date', 'event' => 'Joined / Left', 'employee_id' => 'ID', 'name' => 'Name',
            'department' => 'Department', 'designation' => 'Designation', 'service' => 'Service Time',
        ]);
    }

    /** What each active employee earns now, part by part. */
    protected function salaryStructure(array $filters): array
    {
        $employees = $this->employees($filters)->where('status', 'active')->with('department:id,name')->get();
        $structures = $this->currentStructures($employees->pluck('id'));

        return $this->table($employees->map(function (Employee $employee) use ($structures): array {
            $structure = $structures->get($employee->id);

            return [
                'employee_id' => $employee->employee_id,
                'name'        => $employee->name,
                'department'  => $employee->department?->name,
                'since'       => $structure?->effective_from?->format('d M Y') ?? 'Not set',
                'basic'       => (float) $structure?->basic_salary,
            ] + collect(self::ALLOWANCES)->map(fn (string $label, string $column): float => (float) $structure?->{$column})->all()
                + ['gross' => (float) $structure?->gross_salary];
        }), ['employee_id' => 'ID', 'name' => 'Name', 'department' => 'Department', 'since' => 'Effective From'],
            ['basic' => 'Basic'] + self::ALLOWANCES + ['gross' => 'Gross Salary']);
    }

    /** One line per employee and month. */
    protected function salarySheet(array $filters): array
    {
        return $this->table($this->payrolls($filters)->map(fn (Payroll $payroll): array => [
            'month'       => $this->monthName($payroll),
            'employee_id' => $payroll->employee?->employee_id,
            'name'        => $payroll->employee?->name,
            'department'  => $payroll->employee?->department?->name,
        ] + $this->payrollFigures($payroll)),
            ['month' => 'Month', 'employee_id' => 'ID', 'name' => 'Name', 'department' => 'Department'], $this->payrollColumns());
    }

    protected function payrollSummary(array $filters): array
    {
        return $this->table($this->payrolls($filters)->groupBy($this->monthName(...))->map(function (Collection $payrolls, string $month): array {
            $figures = $payrolls->map($this->payrollFigures(...));

            return ['month' => $month, 'employees' => (string) $payrolls->count()]
                + collect($this->payrollColumns())->map(fn (string $label, string $key): float => (float) $figures->sum($key))->all();
        }), ['month' => 'Month', 'employees' => 'Employees'], $this->payrollColumns());
    }

    /** Salary paid out, and salary kept back against an advance. */
    protected function salaryPayments(array $filters): array
    {
        $payments = PayrollPayment::query()->with('payroll.employee.department:id,name')
            ->whereNotNull('transaction_id')
            ->whereDate('payment_date', '>=', $filters['from']->toDateString())->whereDate('payment_date', '<=', $filters['to']->toDateString())
            ->when($filters['department'], fn (Builder $query, mixed $id) => $query->whereHas('payroll.employee', fn (Builder $employee) => $employee->where('department_id', $id)))
            ->orderBy('payment_date')->orderBy('id')
            ->get();

        return $this->table($payments->map(function (PayrollPayment $payment): array {
            $recovered = $payment->payment_method === 'advance';

            return [
                'date'       => Carbon::parse($payment->payment_date)->format('d M Y'),
                'name'       => $payment->payroll?->employee?->name,
                'department' => $payment->payroll?->employee?->department?->name,
                'month'      => $payment->payroll ? $this->monthName($payment->payroll) : null,
                'method'     => $recovered ? 'Advance recovery' : Str::headline((string) $payment->payment_method),
                'reference'  => $payment->reference_no,
                'paid'       => $recovered ? 0.0 : (float) $payment->amount,
                'recovered'  => $recovered ? (float) $payment->amount : 0.0,
            ];
        }), ['date' => 'Date', 'name' => 'Employee', 'department' => 'Department', 'month' => 'Salary Month', 'method' => 'Method', 'reference' => 'Reference'],
            ['paid' => 'Paid', 'recovered' => 'Kept For Advance']);
    }

    /** Every advance given in the period, recovered or not. */
    protected function advanceRegister(array $filters): array
    {
        $advances = EmployeeAdvance::query()->with('employee.department:id,name')
            ->whereNotNull('transaction_id')->whereNotIn('status', ['rejected', 'cancelled'])
            ->whereDate('advance_date', '>=', $filters['from']->toDateString())->whereDate('advance_date', '<=', $filters['to']->toDateString())
            ->when($filters['department'], fn (Builder $query, mixed $id) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $id)))
            ->orderBy('advance_date')->orderBy('id')
            ->get();

        return $this->table($advances->map(fn (EmployeeAdvance $advance): array => [
            'date'       => $advance->advance_date->format('d M Y'),
            'name'       => $advance->employee?->name,
            'department' => $advance->employee?->department?->name,
            'note'       => $advance->notes,
            'status'     => match ($advance->status) {
                'cleared' => 'Recovered',
                'partial' => 'Partly recovered',
                default   => 'Not recovered',
            },
            'amount'     => (float) $advance->amount,
            'recovered'  => (float) $advance->adjusted_amount,
            'remaining'  => (float) $advance->remaining_amount,
        ]), ['date' => 'Date', 'name' => 'Employee', 'department' => 'Department', 'note' => 'Note', 'status' => 'Status'],
            ['amount' => 'Advance', 'recovered' => 'Recovered', 'remaining' => 'Remaining']);
    }

    // ── Shared ───────────────────────────────────────────────────────────────

    private function employees(array $filters): Builder
    {
        return Employee::query()->when($filters['department'], fn (Builder $query, mixed $id) => $query->where('department_id', $id))->orderBy('name');
    }

    /** Payrolls of the months the period touches, oldest first. */
    private function payrolls(array $filters): Collection
    {
        return Payroll::query()->with('employee.department:id,name')
            ->withSum(['payments as total_paid' => fn ($query) => $query->whereNotNull('transaction_id')], 'amount')
            ->whereRaw('(year * 100 + month) BETWEEN ? AND ?', [(int) $filters['from']->format('Ym'), (int) $filters['to']->format('Ym')])
            ->when($filters['department'], fn (Builder $query, mixed $id) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $id)))
            ->orderBy('year')->orderBy('month')->orderBy('id')
            ->get();
    }

    private function payrollColumns(): array
    {
        return ['basic' => 'Basic', 'allowance' => 'Allowance', 'bonus' => 'Bonus', 'deduction' => 'Deduction', 'net' => 'Net Salary', 'paid' => 'Paid', 'due' => 'Due'];
    }

    /** @return array<string, float> */
    private function payrollFigures(Payroll $payroll): array
    {
        return [
            'basic'     => (float) $payroll->basic_salary,
            'allowance' => (float) $payroll->allowance_total,
            'bonus'     => (float) $payroll->bonus_total,
            'deduction' => (float) $payroll->deduction_total,
            'net'       => (float) $payroll->net_salary,
            'paid'      => $payroll->total_paid,
            'due'       => $payroll->due_amount,
        ];
    }

    private function monthName(Payroll $payroll): string
    {
        return Carbon::create($payroll->year, $payroll->month)->format('M Y');
    }

    /** @return Collection<int, SalaryStructure> the structure in force today, by employee */
    private function currentStructures(Collection $employeeIds): Collection
    {
        return SalaryStructure::query()->whereIn('employee_id', $employeeIds)->where('status', true)
            ->whereDate('effective_from', '<=', today()->toDateString())
            ->orderBy('effective_from')->orderBy('id')
            ->get()->keyBy('employee_id');
    }

    private function serviceTime(Employee $employee): ?string
    {
        // Without an exit date nobody knows how long someone who left was here.
        if (! $employee->joining_date || ($employee->status !== 'active' && ! $employee->exit_date)) {
            return null;
        }

        $months = (int) $employee->joining_date->diffInMonths($employee->exit_date ?? today());

        return $months < 0 ? null : trim((intdiv($months, 12) ? intdiv($months, 12).'y ' : '').($months % 12).'m');
    }
}
