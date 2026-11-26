<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Organisation;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Demo data is available only in the local environment.');

            return;
        }

        Organisation::actingAs(Organisation::DEFAULT_ID, fn () => DB::transaction(function () {
            $admin = User::firstOrCreate(['email' => 'demo@workflowcraft.test'], [
                'name' => 'Jordan Lee',
                'password' => 'workflowcraft-local',
            ]);
            $admin->role = 'admin';
            $admin->save();
            $admin->memberships()->updateOrCreate(['organisation_id' => Organisation::DEFAULT_ID], ['role' => 'admin', 'accepted_at' => now()]);

            $leads = collect(['Avery Chen', 'Taylor James', 'Morgan Patel'])->mapWithKeys(function ($name) {
                $email = str_replace(' ', '.', strtolower($name)).'@workflowcraft.test';

                $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => str()->random(48)]);
                $user->memberships()->firstOrCreate(['organisation_id' => Organisation::DEFAULT_ID], ['role' => 'staff', 'accepted_at' => now()]);

                return [$name => $user];
            });

            $rows = [
                ['WC-1048', 'Harbour precinct upgrade', 'Seabrook Developments', 'Fremantle', 'Avery Chen', 120, 76, 'In progress', 'Structural drawings are in review.'],
                ['WC-1047', 'North campus expansion', 'Westhaven Education', 'Joondalup', 'Taylor James', 96, 38, 'Waiting on client', 'Awaiting feedback on the revised scope.'],
                ['WC-1046', 'Depot condition assessment', 'Redgum Logistics', 'Welshpool', 'Morgan Patel', 48, 53, 'Site visit', 'Follow-up inspection booked for Thursday.'],
                ['WC-1045', 'Town centre drainage', 'Banksia Property Group', 'Midland', 'Avery Chen', 80, 71, 'Ready to invoice', 'Final report issued to the client.'],
                ['WC-1044', 'Riverside retaining works', 'Shoreline Civil', 'South Perth', 'Taylor James', 64, 16, 'In progress', 'Concept options are being assessed.'],
                ['WC-1043', 'Warehouse fit-out review', 'Redgum Logistics', 'Kewdale', 'Morgan Patel', 35, 26, 'Waiting on client', 'Awaiting equipment specifications.'],
                ['WC-1042', 'Coastal access upgrades', 'Seabrook Developments', 'Scarborough', 'Avery Chen', 54, 54, 'Ready to invoice', 'Client accepted the completion package.'],
            ];

            foreach ($rows as $index => [$number, $name, $client, $location, $lead, $budget, $used, $status, $note]) {
                $job = WorkJob::firstOrCreate(['job_number' => $number], [
                    'client_id' => Client::firstOrCreate(['name' => $client])->id,
                    'manager_id' => $leads[$lead]->id,
                    'name' => $name,
                    'location' => $location,
                    'budget_hours' => $budget,
                    'hours_used' => $used,
                ]);

                if ($job->wasRecentlyCreated) {
                    $update = $job->updates()->make(['user_id' => $leads[$lead]->id, 'status_label' => $status, 'note' => $note]);
                    $update->created_at = now()->subHours($index * 5 + 1);
                    $update->save();
                }
            }
        }));
    }
}
