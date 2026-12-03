<?php

namespace Database\Seeders;

use App\Domain\Organization\Models\BusinessUnit;
use App\Domain\Organization\Models\CostCenter;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Project;
use App\Enums\ProjectStatus;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $businessUnits = [
            ['code' => 'AZ', 'name' => 'Azare'],
            ['code' => 'BA', 'name' => 'Bauchi'],
            ['code' => 'BU', 'name' => 'Bukuru'],
            ['code' => 'GB', 'name' => 'Gboko'],
            ['code' => 'JO', 'name' => 'Jos Metro'],
            ['code' => 'MA', 'name' => 'Makurdi'],
            ['code' => 'GM', 'name' => 'Gombe'],
            ['code' => 'OT', 'name' => 'Otukpo'],
            ['code' => 'WM', 'name' => 'West of Mines'],
        ];

        foreach ($businessUnits as $businessUnit) {
            BusinessUnit::updateOrCreate(
                ['code' => $businessUnit['code']],
                [
                    'name' => $businessUnit['name'],
                    'description' => $businessUnit['name'].' operations',
                    'is_active' => true,
                ],
            );
        }

        $departments = [
            ['code' => 'DEPT-TECH', 'name' => 'Technical'],
            ['code' => 'DEPT-FIN', 'name' => 'Finance'],
            ['code' => 'DEPT-OPS', 'name' => 'Operations'],
            ['code' => 'DEPT-PROC', 'name' => 'Procurement'],
            ['code' => 'DEPT-MAINT', 'name' => 'Maintenance'],
        ];

        foreach ($departments as $department) {
            Department::updateOrCreate(['code' => $department['code']], [...$department, 'is_active' => true]);
        }

        $costCenters = [
            ['department_id' => Department::where('code', 'DEPT-TECH')->value('id'), 'code' => 'CC-TECH-01', 'name' => 'Technical Operations'],
            ['department_id' => Department::where('code', 'DEPT-FIN')->value('id'), 'code' => 'CC-FIN-01', 'name' => 'Finance Operations'],
            ['department_id' => Department::where('code', 'DEPT-OPS')->value('id'), 'code' => 'CC-OPS-01', 'name' => 'Lekki Operations'],
            ['department_id' => Department::where('code', 'DEPT-PROC')->value('id'), 'code' => 'CC-PROC-01', 'name' => 'Procurement Operations'],
            ['department_id' => Department::where('code', 'DEPT-MAINT')->value('id'), 'code' => 'CC-MAINT-01', 'name' => 'Maintenance Operations'],
        ];

        foreach ($costCenters as $costCenter) {
            CostCenter::updateOrCreate(['code' => $costCenter['code']], [...$costCenter, 'is_active' => true]);
        }

        $projects = [
            [
                'code' => 'PRJ-JO-001',
                'name' => 'Jos Metro Feeder Rehabilitation',
                'department_id' => Department::where('code', 'DEPT-TECH')->value('id'),
                'cost_center_id' => CostCenter::where('code', 'CC-TECH-01')->value('id'),
                'start_date' => now()->subMonths(3)->toDateString(),
                'end_date' => now()->addMonths(9)->toDateString(),
                'status' => ProjectStatus::Active->value,
                'budget_amount' => '45000000.00',
            ],
            [
                'code' => 'PRJ-GM-002',
                'name' => 'Gombe Substation Upgrade',
                'department_id' => Department::where('code', 'DEPT-OPS')->value('id'),
                'cost_center_id' => CostCenter::where('code', 'CC-OPS-01')->value('id'),
                'start_date' => now()->subMonth()->toDateString(),
                'end_date' => now()->addMonths(11)->toDateString(),
                'status' => ProjectStatus::Planned->value,
                'budget_amount' => '78000000.00',
            ],
            [
                'code' => 'PRJ-GK-003',
                'name' => 'Gboko Meter Rollout',
                'department_id' => Department::where('code', 'DEPT-PROC')->value('id'),
                'cost_center_id' => CostCenter::where('code', 'CC-PROC-01')->value('id'),
                'start_date' => now()->subWeeks(2)->toDateString(),
                'end_date' => now()->addMonths(6)->toDateString(),
                'status' => ProjectStatus::Active->value,
                'budget_amount' => '120000000.00',
            ],
        ];

        foreach ($projects as $project) {
            Project::updateOrCreate(['code' => $project['code']], [...$project, 'is_active' => true]);
        }
    }
}
