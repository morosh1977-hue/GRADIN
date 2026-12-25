<?php

namespace Tests\Feature;

use App\Models\SportMatch;
use App\Services\GradinSchema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/* Console analytics admin : accès rôle, KPI, timeline. */
class AdminDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['reservations', 'prices', 'matches', 'users', 'admins'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        GradinSchema::resetReadyFlag();
        GradinSchema::ensure();
    }

    public function test_dashboard_requires_admin_role(): void
    {
        $this->getJson('/api/admin/dashboard')->assertStatus(401);

        $client = $this->postJson('/api/auth/register', [
            'name' => 'Client',
            'email' => 'client@example.ma',
            'password' => 'motdepasse',
        ])->assertCreated();

        $this->withHeader('Authorization', 'Bearer '.$client->json('token'))
            ->getJson('/api/admin/dashboard')
            ->assertStatus(403);
    }

    public function test_admin_sees_dashboard_metrics_after_a_sale(): void
    {
        $client = $this->postJson('/api/auth/register', [
            'name' => 'Youssef',
            'email' => 'youssef@example.ma',
            'password' => 'motdepasse',
        ])->assertCreated();

        $matchId = SportMatch::query()->value('id');
        $this->withHeader('Authorization', 'Bearer '.$client->json('token'))
            ->postJson('/api/matches/'.$matchId.'/reservations', [
                'standId' => 'nord',
                'sector' => '02',
                'block' => 'B',
                'row' => '1',
                'col' => '4',
                'vip' => false,
            ])
            ->assertCreated();

        $admin = $this->postJson('/api/admin/login', [
            'email' => 'admin@gradin.ma',
            'password' => 'Admin1234',
        ])->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$admin->json('token'))
            ->getJson('/api/admin/dashboard?days=7')
            ->assertOk()
            ->assertJsonPath('selectedDays', 7)
            ->assertJsonPath('stats.users.customers', 1)
            ->assertJsonPath('stats.tickets.total_issued', 1)
            ->assertJsonPath('recentUsers.0.email', 'youssef@example.ma')
            ->assertJsonStructure([
                'stats' => ['users', 'events', 'reservations', 'financial', 'tickets'],
                'salesTimeline' => ['labels', 'revenue', 'orders'],
                'topEvents',
                'categoryBreakdown' => ['labels', 'revenue', 'tickets'],
                'salesBreakdown' => ['total', 'vip', 'standard', 'vip_share', 'stands'],
                'recentOrders',
            ]);
    }
}
