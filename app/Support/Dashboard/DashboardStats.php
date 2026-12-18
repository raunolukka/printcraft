<?php

namespace App\Support\Dashboard;

use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ülevaate numbrid: viimase 12 kuu pakkumised ja võidetud tööd, prinditud detailid ja tunnid,
 * praegune töö staatuste kaupa.
 *
 * Andmeid on vähe (paarsada tellimust aastas), seega rühmitatakse PHP-s, mitte SQL-is.
 */
class DashboardStats
{
    /** Tellimus loetakse võidetuks, kui klient kinnitas */
    public const WON = [OrderStatus::Confirmed, OrderStatus::Printing, OrderStatus::Ready, OrderStatus::Delivered];

    /** @var list<CarbonImmutable> kuude algused, vanim enne */
    private array $months;

    public function __construct(?CarbonImmutable $now = null, int $monthCount = 12)
    {
        $now ??= CarbonImmutable::now();
        $start = $now->startOfMonth()->subMonths($monthCount - 1);
        $this->months = [];
        for ($i = 0; $i < $monthCount; $i++) {
            $this->months[] = $start->addMonths($i);
        }
    }

    /**
     * @return list<string> kuu lühinimed graafiku telje jaoks
     */
    public function monthLabels(): array
    {
        $names = ['jaan', 'veebr', 'märts', 'apr', 'mai', 'juuni', 'juuli', 'aug', 'sept', 'okt', 'nov', 'dets'];

        return array_map(fn (CarbonImmutable $m) => $names[$m->month - 1].($m->month === 1 ? ' '.$m->format('y') : ''), $this->months);
    }

    /**
     * @return list<string> kuu nimi koos aastaga (vihjete ja tabeli jaoks)
     */
    public function monthTitles(): array
    {
        $names = ['jaanuar', 'veebruar', 'märts', 'aprill', 'mai', 'juuni', 'juuli', 'august', 'september', 'oktoober', 'november', 'detsember'];

        return array_map(fn (CarbonImmutable $m) => $names[$m->month - 1].' '.$m->year, $this->months);
    }

    /**
     * Pakutud ja võidetud summa (km-ta) kuude kaupa. Tellimus läheb selle kuu alla,
     * kus saadeti esimene pakkumine; summa on viimase pakkumise oma.
     *
     * @return array{offered: list<float>, won: list<float>, offered_count: int, won_count: int}
     */
    public function quotes(): array
    {
        $offered = array_fill(0, count($this->months), 0.0);
        $won = $offered;
        $offeredCount = 0;
        $wonCount = 0;

        $orders = Order::query()
            ->whereHas('quotes', fn ($q) => $q->where('issued_at', '>=', $this->months[0]->toDateString()))
            // Seosel on vaikimisi uusim ees, siin on vaja vanim ees
            ->with(['quotes' => fn ($q) => $q->reorder('version')])
            ->get();

        foreach ($orders as $order) {
            $first = $order->quotes->first();
            $latest = $order->quotes->last();
            $index = $this->monthIndex($first->issued_at);
            if ($index === null) {
                continue;
            }

            $total = (float) $latest->total;
            $offered[$index] += $total;
            $offeredCount++;

            if (in_array($order->status, self::WON, true)) {
                $won[$index] += $total;
                $wonCount++;
            }
        }

        return ['offered' => $offered, 'won' => $won, 'offered_count' => $offeredCount, 'won_count' => $wonCount];
    }

    /**
     * Valmis saanud tööde detailid, printimise tunnid, plaadid ja kulunud materjal kuude kaupa.
     * Ebaõnnestunud katse = üks plaat uuesti (aeg ja materjal plaadi keskmise järgi).
     *
     * @return array{parts: list<int>, hours: list<float>, plates: list<int>, kg: list<float>}
     */
    public function printed(): array
    {
        $count = count($this->months);
        $parts = array_fill(0, $count, 0);
        $hours = array_fill(0, $count, 0.0);
        $plates = array_fill(0, $count, 0);
        $kg = array_fill(0, $count, 0.0);

        $orders = Order::query()
            ->where('completed_at', '>=', $this->months[0])
            ->whereIn('status', [OrderStatus::Ready->value, OrderStatus::Delivered->value])
            ->with('items')
            ->get();

        foreach ($orders as $order) {
            $index = $this->monthIndex($order->completed_at);
            if ($index === null) {
                continue;
            }

            foreach ($order->items as $item) {
                $failed = (int) $item->failed_attempts;
                $perPlate = $item->plates > 0 ? 1 / $item->plates : 0;

                $parts[$index] += $item->quantity;
                $plates[$index] += $item->plates + ($item->plates > 0 ? $failed : 0);
                $hours[$index] += $item->print_minutes * (1 + $failed * $perPlate) / 60;
                $kg[$index] += (float) $item->grams * (1 + $failed * $perPlate) / 1000;
            }
        }

        return [
            'parts' => $parts,
            'hours' => array_map(fn ($h) => round($h, 1), $hours),
            'plates' => $plates,
            'kg' => array_map(fn ($v) => round($v, 2), $kg),
        ];
    }

    /**
     * Avatud tööd staatuste kaupa.
     *
     * @return array<string, int> staatuse väärtus => arv
     */
    public function openByStatus(): array
    {
        $counts = Order::query()->open()->get(['status'])->countBy(fn (Order $o) => $o->status->value);

        $result = [];
        foreach ([OrderStatus::Inquiry, OrderStatus::Quoted, OrderStatus::Confirmed, OrderStatus::Printing, OrderStatus::Ready] as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $result;
    }

    /**
     * Pooleliolevad tööd tähtaja järgi: hilinenud ja vastamata ees.
     *
     * @return Collection<int, Order>
     */
    public function currentWork(int $limit = 10): Collection
    {
        return Order::query()
            ->open()
            ->with(['customer', 'items'])
            ->get()
            ->sortBy(fn (Order $o) => [
                $o->isOverdue() || $o->isUnanswered() ? 0 : 1,
                $o->due_date?->timestamp ?? PHP_INT_MAX,
                $o->received_at->timestamp,
            ])
            ->take($limit)
            ->values();
    }

    private function monthIndex(?\DateTimeInterface $date): ?int
    {
        if ($date === null) {
            return null;
        }
        $key = $date->format('Y-m');
        foreach ($this->months as $i => $month) {
            if ($month->format('Y-m') === $key) {
                return $i;
            }
        }

        return null;
    }
}
