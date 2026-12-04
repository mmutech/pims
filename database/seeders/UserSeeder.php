<?php

namespace Database\Seeders;

use App\Domain\Organization\Models\CostCenter;
use App\Domain\Organization\Models\Department;
use App\Domain\Warehouse\Models\Warehouse;
use App\Enums\UserStatus;
use App\Enums\WarehouseAccessLevel;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $tech = Department::where('code', 'DEPT-TECH')->first();
        $finance = Department::where('code', 'DEPT-FIN')->first();
        $procurement = Department::where('code', 'DEPT-PROC')->first();
        $techCostCenter = CostCenter::where('code', 'CC-TECH-01')->first();
        $centralStore = Warehouse::where('code', 'CENTRAL-STORE-JEDC')->first();
        $josCentral = Warehouse::where('code', 'JO-REGIONAL-STORE')->first();
        $tudunWada = Warehouse::where('code', 'TW-JO-STORE')->first();

        $users = [
            [
                'email' => 'admin@jedplc.com',
                'name' => 'Super Administrator',
                'employee_number' => 'EMP-0001',
                'job_title' => 'System Owner',
                'role' => 'Super Administrator',
                'department_id' => null,
                'cost_center_id' => null,
            ],
            [
                'email' => 'sysadmin@jedplc.com',
                'name' => 'System Administrator',
                'employee_number' => 'EMP-0002',
                'job_title' => 'ICT Systems Administrator',
                'role' => 'System Administrator',
                'department_id' => null,
                'cost_center_id' => null,
            ],
            [
                'email' => 'executive@jedplc.com',
                'name' => 'Chief Operating Officer',
                'employee_number' => 'EMP-0003',
                'job_title' => 'Chief Operating Officer',
                'role' => 'Executive',
                'department_id' => null,
                'cost_center_id' => null,
            ],
            [
                'email' => 'procurement.manager@jedplc.com',
                'name' => 'Procurement Manager',
                'employee_number' => 'EMP-0004',
                'job_title' => 'Head of Procurement',
                'role' => 'Procurement Manager',
                'department_id' => $procurement?->id,
                'cost_center_id' => null,
                'warehouse' => $josCentral,
                'access_level' => WarehouseAccessLevel::View,
            ],
            [
                'email' => 'procurement.officer@jedplc.com',
                'name' => 'Procurement Officer',
                'employee_number' => 'EMP-0005',
                'job_title' => 'Procurement Officer',
                'role' => 'Procurement Officer',
                'department_id' => $procurement?->id,
                'cost_center_id' => null,
                'warehouse' => $josCentral,
                'access_level' => WarehouseAccessLevel::View,
            ],
            [
                'email' => 'inventory.officer@jedplc.com',
                'name' => 'JEDC Inventory Officer',
                'employee_number' => 'EMP-0006',
                'job_title' => 'Inventory Officer',
                'role' => 'Inventory Officer',
                'department_id' => $tech?->id,
                'cost_center_id' => $techCostCenter?->id,
                'warehouse' => $centralStore,
                'access_level' => WarehouseAccessLevel::Manage,
            ],
            [
                'email' => 'store.officer@jedplc.com',
                'name' => 'Tudun Wada Store Officer',
                'employee_number' => 'EMP-0007',
                'job_title' => 'Store Officer',
                'role' => 'Store Officer',
                'department_id' => $tech?->id,
                'cost_center_id' => $techCostCenter?->id,
                'warehouse' => $tudunWada,
                'access_level' => WarehouseAccessLevel::Operate,
            ],
            [
                'email' => 'project.manager@jedplc.com',
                'name' => 'Jos Metro Project Manager',
                'employee_number' => 'EMP-0008',
                'job_title' => 'Project Manager',
                'role' => 'Project Manager',
                'department_id' => $tech?->id,
                'cost_center_id' => $techCostCenter?->id,
            ],
            [
                'email' => 'requester@jedplc.com',
                'name' => 'Technical Requester',
                'employee_number' => 'EMP-0009',
                'job_title' => 'Technical Officer',
                'role' => 'Department Requester',
                'department_id' => $tech?->id,
                'cost_center_id' => $techCostCenter?->id,
            ],
            [
                'email' => 'auditor@jedplc.com',
                'name' => 'Internal Auditor',
                'employee_number' => 'EMP-0010',
                'job_title' => 'Internal Auditor',
                'role' => 'Auditor',
                'department_id' => $finance?->id,
                'cost_center_id' => null,
            ],
            [
                'email' => 'jos.manager@jedplc.com',
                'name' => 'Jos Metro Inventory Officer',
                'employee_number' => 'EMP-0011',
                'job_title' => 'Inventory Officer',
                'role' => 'Inventory Officer',
                'department_id' => null,
                'cost_center_id' => null,
                'warehouse' => $josCentral,
                'access_level' => WarehouseAccessLevel::Manage,
            ],
            [
                'email' => 'quality.inspector@jedplc.com',
                'name' => 'Quality Inspector',
                'employee_number' => 'EMP-0012',
                'job_title' => 'Quality Assurance Inspector',
                'role' => 'Quality Inspector',
                'department_id' => $tech?->id,
                'cost_center_id' => $techCostCenter?->id,
                'warehouse' => $tudunWada,
                'access_level' => WarehouseAccessLevel::Operate,
            ],
        ];

        foreach ($users as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'employee_number' => $data['employee_number'],
                    'job_title' => $data['job_title'],
                    'phone' => '+234 800 '.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
                    'department_id' => $data['department_id'],
                    'cost_center_id' => $data['cost_center_id'],
                    'status' => UserStatus::Active,
                    'email_verified_at' => now(),
                    'password' => Hash::make('password'),
                ],
            );

            $user->syncRoles([$data['role']]);

            if (isset($data['warehouse']) && $data['warehouse'] !== null) {
                $user->warehouseAccess()->updateOrCreate(
                    ['warehouse_id' => $data['warehouse']->id],
                    [
                        'access_level' => $data['access_level'] ?? WarehouseAccessLevel::Operate,
                        'is_primary' => true,
                        'granted_at' => now(),
                        'revoked_at' => null,
                    ],
                );
            }
        }
    }
}
