<?php

namespace Database\Seeders;

use App\Domain\Organization\Models\BusinessUnit;
use App\Domain\Warehouse\Models\Warehouse;
use App\Enums\WarehouseLocationType;
use App\Enums\WarehouseType;
use Illuminate\Database\Seeder;

class WarehouseSeeder extends Seeder
{
    public function run(): void
    {
        $jos = BusinessUnit::where('code', 'JO')->firstOrFail();
        $bukuru = BusinessUnit::where('code', 'BU')->firstOrFail();
        $bauchi = BusinessUnit::where('code', 'BA')->firstOrFail();
        $azare = BusinessUnit::where('code', 'AZ')->firstOrFail();
        $gombe = BusinessUnit::where('code', 'GM')->firstOrFail();
        $makurdi = BusinessUnit::where('code', 'MA')->firstOrFail();
        $gboko = BusinessUnit::where('code', 'GB')->firstOrFail();
        $otukpo = BusinessUnit::where('code', 'OT')->firstOrFail();
        $westOfMines = BusinessUnit::where('code', 'WM')->firstOrFail();

        $warehouses = [
            [
                'code' => 'CENTRAL-STORE-JEDC',
                'name' => 'JEDC Central Store',
                'business_unit_id' => $jos->id,
                'type' => WarehouseType::Central->value,
                'city' => 'Jos North',
                'state' => 'Plateau',
                'country' => 'Nigeria',
                'address' => 'Bauchi Road, Jos North, Plateau State',
                'phone' => '+234 700 100 0001',
                'email' => 'central.store@jedplc.com',
            ],
            [
                'code' => 'JO-REGIONAL-STORE',
                'name' => 'Jos Metro Regional Store',
                'business_unit_id' => $jos->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Jos',
                'state' => 'Plateau',
                'country' => 'Nigeria',
                'address' => 'Murtala Mohammed Way, Jos',
                'phone' => '+234 700 100 0002',
                'email' => 'jos.store@jedplc.com',
            ],
            [
                'code' => 'BU-REGIONAL-STORE',
                'name' => 'Bukuru Regional Store',
                'business_unit_id' => $bukuru->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Bukuru',
                'state' => 'Plateau',
                'country' => 'Nigeria',
                'address' => 'Express Road, Bukuru',
                'phone' => '+234 700 100 0003',
                'email' => 'bukuru.store@jedplc.com',
            ],
            [
                'code' => 'BA-REGIONAL-STORE',
                'name' => 'Bauchi Regional Store',
                'business_unit_id' => $bauchi->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Bauchi',
                'state' => 'Bauchi',
                'country' => 'Nigeria',
                'address' => 'State Lowcost Road, Bauchi',
                'phone' => '+234 700 100 0004',
                'email' => 'bauchi.store@jedplc.com',
            ],
            [
                'code' => 'AZ-REGIONAL-STORE',
                'name' => 'Azare Regional Store',
                'business_unit_id' => $azare->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Azare',
                'state' => 'Bauchi',
                'country' => 'Nigeria',
                'address' => 'Main Road, Azare',
                'phone' => '+234 700 100 0005',
                'email' => 'azare.store@jedplc.com',
            ],
            [
                'code' => 'GM-REGIONAL-STORE',
                'name' => 'Gombe Regional Store',
                'business_unit_id' => $gombe->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Gombe',
                'state' => 'Gombe',
                'country' => 'Nigeria',
                'address' => 'Gombe Road, Gombe',
                'phone' => '+234 700 100 0006',
                'email' => 'gombe.store@jedplc.com',
            ],
            [
                'code' => 'MA-REGIONAL-STORE',
                'name' => 'Makurdi Regional Store',
                'business_unit_id' => $makurdi->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Makurdi',
                'state' => 'Benue',
                'country' => 'Nigeria',
                'address' => 'Makurdi Road, Makurdi',
                'phone' => '+234 700 100 0007',
                'email' => 'makurdi.store@jedplc.com',
            ],
            [
                'code' => 'GB-REGIONAL-STORE',
                'name' => 'Gboko Regional Store',
                'business_unit_id' => $gboko->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Gboko',
                'state' => 'Benue',
                'country' => 'Nigeria',
                'address' => 'Gboko Road, Gboko',
                'phone' => '+234 700 100 0008',
                'email' => 'gboko.store@jedplc.com',
            ],
            [
                'code' => 'OT-REGIONAL-STORE',
                'name' => 'Otukpo Regional Store',
                'business_unit_id' => $otukpo->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Otukpo',
                'state' => 'Benue',
                'country' => 'Nigeria',
                'address' => 'Otukpo Road, Otukpo',
                'phone' => '+234 700 100 0009',
                'email' => 'otukpo.store@jedplc.com',
            ],
            [
                'code' => 'WM-REGIONAL-STORE',
                'name' => 'West of Mines Regional Store',
                'business_unit_id' => $westOfMines->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Jos North',
                'state' => 'Plateau',
                'country' => 'Nigeria',
                'address' => 'West of Mines Road, Jos North',
                'phone' => '+234 700 100 0010',
                'email' => 'westofmines.store@jedplc.com',
            ],
            [
                'code' => 'TW-JO-STORE',
                'name' => 'Tudun Wada Jos Store',
                'business_unit_id' => $westOfMines->id,
                'type' => WarehouseType::Regional->value,
                'city' => 'Jos',
                'state' => 'Plateau',
                'country' => 'Nigeria',
                'address' => 'Jos Road, Jos',
                'phone' => '+234 700 100 0011',
                'email' => 'tudunwada.store@jedplc.com',
            ],
        ];

        foreach ($warehouses as $warehouse) {
            $model = Warehouse::updateOrCreate(
                ['code' => $warehouse['code']],
                [...$warehouse, 'is_active' => true],
            );

            $this->seedLocations($model);
        }
    }

    private function seedLocations(Warehouse $warehouse): void
    {
        $locations = [
            ['code' => 'REC', 'name' => 'Receiving Bay', 'type' => WarehouseLocationType::Receiving],
            ['code' => 'MAIN', 'name' => 'Main Storage', 'type' => WarehouseLocationType::Storage],
            ['code' => 'QUAR', 'name' => 'Quarantine Area', 'type' => WarehouseLocationType::Quarantine],
            ['code' => 'RET', 'name' => 'Returns Area', 'type' => WarehouseLocationType::Returns],
        ];

        if ($warehouse->type === WarehouseType::Transit) {
            $locations = [
                ['code' => 'TRANSIT', 'name' => 'In-Transit Staging', 'type' => WarehouseLocationType::InTransit],
            ];
        }

        foreach ($locations as $location) {
            $model = $warehouse->locations()->updateOrCreate(
                ['code' => $location['code']],
                [
                    'name' => $location['name'],
                    'type' => $location['type']->value,
                    'description' => $location['name'].' at '.$warehouse->name,
                    'is_active' => true,
                ],
            );

            if ($location['type'] === WarehouseLocationType::Storage) {
                foreach (['A1', 'A2', 'B1', 'B2'] as $index => $binCode) {
                    $model->bins()->updateOrCreate(
                        ['code' => $binCode],
                        [
                            'name' => 'Rack '.$binCode,
                            'max_capacity' => (string) (1000 + ($index * 500)),
                            'is_active' => true,
                        ],
                    );
                }
            }
        }
    }
}
