<?php

namespace App\Http\Controllers\Api\Mobile\Concerns;

use App\Domain\Organization\Models\CostCenter;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Project;
use App\Domain\Warehouse\Models\Warehouse;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

trait SerializesDistribution
{
    /**
     * @return array{id: int, name: string}|null
     */
    protected function departmentData(?Department $department): ?array
    {
        return $department === null ? null : [
            'id' => $department->id,
            'name' => $department->name,
        ];
    }

    /**
     * @return array{id: int, code: string, name: string}|null
     */
    protected function warehouseData(?Warehouse $warehouse): ?array
    {
        return $warehouse === null ? null : [
            'id' => $warehouse->id,
            'code' => $warehouse->code,
            'name' => $warehouse->name,
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    protected function projectData(?Project $project): ?array
    {
        return $project === null ? null : [
            'id' => $project->id,
            'name' => $project->name,
        ];
    }

    /**
     * @return array{id: int, name: string, email: string}|null
     */
    protected function userData(?User $user): ?array
    {
        return $user === null ? null : [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ];
    }

    /**
     * @return array{
     *     warehouses: list<array{id: int, code: string, name: string}>,
     *     departments: list<array{id: int, name: string}>,
     *     cost_centers: list<array{id: int, name: string}>,
     *     projects: list<array{id: int, name: string}>,
     *     priorities: list<array{value: string, label: string}>
     * }
     */
    protected function distributionOptions(User $user): array
    {
        $warehouses = Warehouse::query()
            ->where('is_active', true)
            ->when(
                ! $user->hasGlobalAccess(),
                fn (Builder $query) => $query->whereIn('id', $user->activeWarehouseIds()),
            )
            ->orderBy('name')
            ->get()
            ->map(fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
            ])
            ->values()
            ->all();

        $departments = Department::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Department $department): array => [
                'id' => $department->id,
                'name' => $department->name,
            ])
            ->values()
            ->all();

        $costCenters = CostCenter::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (CostCenter $costCenter): array => [
                'id' => $costCenter->id,
                'name' => $costCenter->name,
            ])
            ->values()
            ->all();

        $projects = Project::query()
            ->where('is_active', true)
            ->when(
                ! $user->hasGlobalAccess(),
                fn (Builder $query) => $query->where(function (Builder $query) use ($user): void {
                    $query->where('manager_id', $user->id)
                        ->orWhereHas('members', fn (Builder $query) => $query
                            ->where('user_id', $user->id)
                            ->where('is_active', true));
                }),
            )
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
            ])
            ->values()
            ->all();

        return [
            'warehouses' => $warehouses,
            'departments' => $departments,
            'cost_centers' => $costCenters,
            'projects' => $projects,
            'priorities' => [
                ['value' => 'low', 'label' => 'Low'],
                ['value' => 'normal', 'label' => 'Normal'],
                ['value' => 'high', 'label' => 'High'],
                ['value' => 'urgent', 'label' => 'Urgent'],
            ],
        ];
    }

    protected function runDomainAction(callable $callback, string $field = 'document'): mixed
    {
        try {
            return $callback();
        } catch (DomainException $exception) {
            throw ValidationException::withMessages([
                $field => [$exception->getMessage()],
            ]);
        }
    }
}
