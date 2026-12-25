<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Reservation;
use App\Models\SportMatch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/*
 * Analytics GRADIN pour la console d'administration.
 * Pas de passerelle de paiement : le CA est la somme des prix figés sur les billets.
 */
class AnalyticsService
{
    private const SEATS_PER_SECTOR = 384;

    /* Métriques globales : comptes, matchs, ventes, CA, occupation. */
    public function getAdminGlobalStats(): array
    {
        $customersCount = User::query()->count();
        $adminsCount = Admin::query()->count();
        $eventsCount = SportMatch::query()->count();
        $bySport = SportMatch::query()
            ->select('sport', DB::raw('COUNT(*) as total'))
            ->groupBy('sport')
            ->pluck('total', 'sport');

        $reservations = Reservation::query()->get(['price', 'vip', 'created_at', 'match_id']);
        $ticketsIssued = $reservations->count();
        $vipTickets = $reservations->where('vip', 1)->count();

        $totalRevenue = (float) $reservations->sum(fn ($row) => (int) ($row->price ?? 0));
        $revenueThisMonth = (float) $reservations
            ->filter(fn ($row) => $this->reservationDay($row->created_at)?->greaterThanOrEqualTo(now()->startOfMonth()))
            ->sum(fn ($row) => (int) ($row->price ?? 0));
        $revenueToday = (float) $reservations
            ->filter(fn ($row) => $this->reservationDay($row->created_at)?->isToday())
            ->sum(fn ($row) => (int) ($row->price ?? 0));

        $averageOrderValue = $ticketsIssued > 0
            ? round($totalRevenue / $ticketsIssued, 2)
            : 0.0;

        $capacity = 0;
        foreach (SportMatch::query()->get() as $match) {
            $capacity += $this->matchCapacity($match);
        }
        $fillRate = $capacity > 0 ? round(($ticketsIssued / $capacity) * 100, 1) : 0.0;

        return [
            'users' => [
                'total' => $customersCount + $adminsCount,
                'customers' => $customersCount,
                'admins' => $adminsCount,
            ],
            'events' => [
                'total' => $eventsCount,
                'football' => (int) ($bySport['football'] ?? 0),
                'basket' => (int) ($bySport['basket'] ?? 0),
                'tennis' => (int) ($bySport['tennis'] ?? 0),
                'ufc' => (int) ($bySport['ufc'] ?? 0),
            ],
            'reservations' => [
                'total' => $ticketsIssued,
                'vip' => $vipTickets,
                'standard' => $ticketsIssued - $vipTickets,
            ],
            'financial' => [
                'total_revenue' => $totalRevenue,
                'revenue_this_month' => $revenueThisMonth,
                'revenue_today' => $revenueToday,
                'average_order_value' => $averageOrderValue,
            ],
            'tickets' => [
                'total_issued' => $ticketsIssued,
                'capacity' => $capacity,
                'fill_rate' => $fillRate,
            ],
        ];
    }

    /* Timeline quotidienne CA + commandes pour Chart.js. */
    public function getSalesTimeline(int $days = 30): array
    {
        $startDate = Carbon::today()->subDays($days - 1);
        $reservations = Reservation::query()->get(['created_at', 'price']);

        $grouped = [];
        foreach ($reservations as $row) {
            $day = $this->reservationDay($row->created_at);
            if (! $day || $day->lt($startDate)) {
                continue;
            }
            $key = $day->format('Y-m-d');
            if (! isset($grouped[$key])) {
                $grouped[$key] = ['revenue' => 0.0, 'orders' => 0];
            }
            $grouped[$key]['revenue'] += (float) ($row->price ?? 0);
            $grouped[$key]['orders']++;
        }

        $labels = [];
        $revenue = [];
        $orders = [];
        for ($i = 0; $i < $days; $i++) {
            $currentDay = $startDate->copy()->addDays($i);
            $dateStr = $currentDay->format('Y-m-d');
            $labels[] = $currentDay->format('d/m');
            $revenue[] = $grouped[$dateStr]['revenue'] ?? 0.0;
            $orders[] = $grouped[$dateStr]['orders'] ?? 0;
        }

        return [
            'labels' => $labels,
            'revenue' => $revenue,
            'orders' => $orders,
        ];
    }

    /* Top matchs par CA puis volume de billets. */
    public function getTopEvents(int $limit = 5): Collection
    {
        $aggregates = Reservation::query()
            ->select(
                'match_id',
                DB::raw('COUNT(*) as tickets_sold_count'),
                DB::raw('SUM(COALESCE(price, 0)) as total_revenue')
            )
            ->groupBy('match_id')
            ->orderByDesc('total_revenue')
            ->orderByDesc('tickets_sold_count')
            ->take($limit)
            ->get()
            ->keyBy('match_id');

        $matches = SportMatch::query()->whereIn('id', $aggregates->keys())->get()->keyBy('id');

        return $aggregates->map(function ($row) use ($matches) {
            $match = $matches->get($row->match_id);

            return [
                'id' => $row->match_id,
                'title' => $match ? $match->home.' — '.$match->away : $row->match_id,
                'sport' => $match?->sport ?? 'football',
                'place' => $match?->place ?? '',
                'tag' => $match?->tag ?? '',
                'tickets_sold_count' => (int) $row->tickets_sold_count,
                'total_revenue' => (float) $row->total_revenue,
            ];
        })->values();
    }

    /* CA et billets par sport (équivalent catégories). */
    public function getCategoryBreakdown(): array
    {
        $labelsMap = [
            'football' => 'Football',
            'basket' => 'Basket',
            'tennis' => 'Tennis',
            'ufc' => 'UFC',
        ];

        $rows = DB::table('reservations')
            ->join('matches', 'matches.id', '=', 'reservations.match_id')
            ->select(
                'matches.sport',
                DB::raw('SUM(COALESCE(reservations.price, 0)) as total_rev'),
                DB::raw('COUNT(reservations.id) as total_tkt')
            )
            ->groupBy('matches.sport')
            ->get()
            ->keyBy('sport');

        $labels = [];
        $revenue = [];
        $tickets = [];
        foreach ($labelsMap as $sport => $label) {
            $labels[] = $label;
            $revenue[] = (float) ($rows[$sport]->total_rev ?? 0);
            $tickets[] = (int) ($rows[$sport]->total_tkt ?? 0);
        }

        return [
            'labels' => $labels,
            'revenue' => $revenue,
            'tickets' => $tickets,
        ];
    }

    /* Répartition VIP / tribunes, à la place des stats bancaires. */
    public function getSalesBreakdown(): array
    {
        $total = Reservation::query()->count();
        $vip = Reservation::query()->where('vip', 1)->count();
        $standard = $total - $vip;
        $vipShare = $total > 0 ? round(($vip / $total) * 100, 1) : 0.0;

        $byStand = Reservation::query()
            ->select('stand_id', DB::raw('COUNT(*) as total'))
            ->groupBy('stand_id')
            ->pluck('total', 'stand_id');

        return [
            'total' => $total,
            'vip' => $vip,
            'standard' => $standard,
            'vip_share' => $vipShare,
            'stands' => [
                'nord' => (int) ($byStand['nord'] ?? 0),
                'est' => (int) ($byStand['est'] ?? 0),
                'sud' => (int) ($byStand['sud'] ?? 0),
                'ouest' => (int) ($byStand['ouest'] ?? 0),
            ],
        ];
    }

    /* Dernières réservations pour le tableau. */
    public function getRecentOrders(int $limit = 6): Collection
    {
        return Reservation::query()
            ->with(['user', 'match'])
            ->orderByDesc('id')
            ->take($limit)
            ->get()
            ->map(fn (Reservation $row) => [
                'code' => $row->code,
                'client' => $row->user?->name ?? 'Client',
                'event' => $row->match ? $row->match->home.' — '.$row->match->away : $row->match_id,
                'amount' => $row->price === null ? 0 : (int) $row->price,
                'vip' => (int) $row->vip === 1,
                'createdAt' => $row->created_at,
            ]);
    }

    /* Dernières inscriptions clients. */
    public function getRecentUsers(int $limit = 5): Collection
    {
        return User::query()
            ->orderByDesc('id')
            ->take($limit)
            ->get()
            ->map(fn (User $user) => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'client',
            ]);
    }

    /* Jour UTC d'un created_at texte. */
    private function reservationDay(?string $createdAt): ?Carbon
    {
        if (! is_string($createdAt) || $createdAt === '') {
            return null;
        }

        try {
            return Carbon::parse($createdAt)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /* Capacité estimée d'un match (4 tribunes × secteurs × 384). */
    private function matchCapacity(SportMatch $match): int
    {
        $place = strtolower((string) $match->place);
        $sport = $match->sport ?: 'football';
        if (str_contains($place, 'bernab')) {
            $sectors = ['nord' => 58, 'sud' => 58, 'ouest' => 50, 'est' => 50];
        } elseif ($sport === 'basket') {
            $sectors = ['nord' => 8, 'sud' => 8, 'ouest' => 6, 'est' => 6];
        } elseif ($sport === 'tennis') {
            $sectors = ['nord' => 4, 'sud' => 4, 'ouest' => 3, 'est' => 3];
        } elseif ($sport === 'ufc') {
            $sectors = ['nord' => 8, 'sud' => 8, 'ouest' => 8, 'est' => 8];
        } else {
            $sectors = ['nord' => 32, 'sud' => 32, 'ouest' => 26, 'est' => 26];
        }

        return array_sum($sectors) * self::SEATS_PER_SECTOR;
    }
}
