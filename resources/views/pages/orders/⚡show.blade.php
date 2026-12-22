<?php

use App\Enums\DeliveryMethod;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingSetting;
use App\Models\Quote;
use App\Support\Quotes\QuoteBuilder;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Order $order;

    // Tellimuse andmed
    public string $status = '';
    public string $title = '';
    public string $description = '';
    public string $source = '';
    public string $received_at = '';
    public string $due_date = '';
    public string $delivery_method = '';
    public string $notes = '';

    // Detaili muutmine
    public ?int $editingItemId = null;
    public string $item_name = '';
    public string $item_actual_labor = '';
    public string $item_failed = '';

    // Käsitsi rida (ilma kalkulaatorita): kogus, ühiku hind ja soovi korral kulu
    public bool $item_manual = false;
    public string $item_quantity = '1';
    public string $item_unit_price = '';
    public string $item_cost = '';
    public string $item_note = '';

    // Kalkulaatoriga detail: mitu prinditavat detaili on ühes tükis/komplektis
    public string $item_parts = '1';

    // Pakkumine
    public int $quote_valid_days = 14;
    public string $quote_language = 'et';
    public string $quote_lead_time = '';
    public string $quote_delivery = '';
    public string $quote_note = '';

    /** Transport kliendile, km-ta. Eraldi rida pakkumisel, mitte detail. */
    public string $quote_shipping = '';

    public function mount(Order $order): void
    {
        $this->order = $order;
        $this->fillForm();

        $default = PricingSetting::current()->quote_validity_days;
        $this->quote_valid_days = in_array($default, Quote::VALIDITY_DAYS, true) ? $default : 14;
        $this->quote_language = $order->customer->language === 'en' ? 'en' : 'et';
        $this->quote_delivery = $order->delivery_method?->value ?? '';
        $this->quote_shipping = $order->shipping_price !== null ? number_format((float) $order->shipping_price, 2, '.', '') : '';
    }

    public function updatedQuoteShipping(): void
    {
        $this->quote_shipping = str_replace(',', '.', trim($this->quote_shipping));
        $this->validateOnly('quote_shipping', ['quote_shipping' => ['nullable', 'numeric', 'min:0', 'max:100000']], attributes: ['quote_shipping' => 'transport']);

        $value = $this->quote_shipping === '' ? null : round((float) $this->quote_shipping, 2);
        $this->order->update(['shipping_price' => $value > 0 ? $value : null]);
        Flux::toast(variant: 'success', text: $value > 0 ? 'Transport '.\App\Support\Format::eur($value).' lisatud tellimusele.' : 'Transport eemaldatud.');
    }

    public function rendering($view, $data): void
    {
        $view->title($this->order->number.' '.$this->order->title);
    }

    #[Computed]
    public function items()
    {
        return $this->order->items()->with('printer')->get();
    }

    #[Computed]
    public function quotes()
    {
        return $this->order->quotes()->get();
    }

    public function updatedStatus(string $value): void
    {
        $status = OrderStatus::tryFrom($value);
        if ($status === null) {
            return;
        }

        $this->order->update([
            'status' => $status,
            'answered_at' => $this->order->answered_at ?? ($status !== OrderStatus::Inquiry ? now() : null),
        ]);
        Flux::toast(text: 'Staatus: '.$status->label().'.');
    }

    public function save(): void
    {
        $data = $this->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'source' => ['required', Rule::enum(OrderSource::class)],
            'received_at' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'delivery_method' => ['nullable', Rule::enum(DeliveryMethod::class)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], attributes: [
            'title' => 'pealkiri', 'received_at' => 'saabumise kuupäev', 'due_date' => 'tähtaeg',
        ]);

        foreach ($data as $key => $value) {
            if ($value === '') {
                $data[$key] = null;
            }
        }

        $this->order->update($data);
        Flux::toast(variant: 'success', text: 'Tellimus salvestatud.');
    }

    /** Uus rida ilma kalkulaatorita (nt modelleerimine, kättesaadud detail, transport). */
    public function addManualItem(): void
    {
        $this->resetValidation();
        $this->reset(['editingItemId', 'item_name', 'item_actual_labor', 'item_failed', 'item_quantity', 'item_unit_price', 'item_cost', 'item_note', 'item_parts']);
        $this->item_manual = true;

        Flux::modal('item-form')->show();
    }

    public function editItem(int $id): void
    {
        $item = $this->findItem($id);

        $this->resetValidation();
        $this->editingItemId = $item->id;
        $this->item_name = $item->name;
        $this->item_actual_labor = (string) ($item->actual_labor_minutes ?? '');
        $this->item_failed = (string) ($item->failed_attempts ?? '');
        $this->item_manual = $item->isManual();
        $this->item_quantity = (string) $item->quantity;
        $this->item_unit_price = (string) ($item->calculation['unit_price'] ?? number_format($item->unitPrice(), 2, '.', ''));
        $this->item_cost = (float) $item->cost > 0 ? number_format((float) $item->cost, 2, '.', '') : '';
        $this->item_note = (string) $item->materials;
        $this->item_parts = (string) max(1, (int) $item->parts_per_unit);

        Flux::modal('item-form')->show();
    }

    public function saveItem(): void
    {
        if ($this->item_manual) {
            $this->saveManualItem();

            return;
        }

        $data = $this->validate([
            'item_name' => ['required', 'string', 'max:200'],
            'item_actual_labor' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'item_failed' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'item_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'item_parts' => ['required', 'integer', 'min:1', 'max:1000'],
        ], attributes: [
            'item_name' => 'nimetus', 'item_actual_labor' => 'tegelik tööaeg', 'item_failed' => 'ebaõnnestunud katsed',
            'item_quantity' => 'kogus kliendile', 'item_parts' => 'detaile ühes tükis',
        ]);

        // Hind jääb samaks: kogus ja detailide arv muudavad ainult tükihinda ja printimise järge
        $this->findItem($this->editingItemId)->update([
            'name' => $data['item_name'],
            'quantity' => (int) $data['item_quantity'],
            'parts_per_unit' => (int) $data['item_parts'],
            'actual_labor_minutes' => $data['item_actual_labor'] === '' || $data['item_actual_labor'] === null ? null : (int) $data['item_actual_labor'],
            'failed_attempts' => $data['item_failed'] === '' || $data['item_failed'] === null ? null : (int) $data['item_failed'],
        ]);

        Flux::modal('item-form')->close();
        Flux::toast(variant: 'success', text: 'Detail salvestatud.');
        unset($this->items);
    }

    private function saveManualItem(): void
    {
        $data = $this->validate([
            'item_name' => ['required', 'string', 'max:200'],
            'item_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'item_unit_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'item_cost' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'item_note' => ['nullable', 'string', 'max:255'],
        ], attributes: [
            'item_name' => 'nimetus', 'item_quantity' => 'kogus', 'item_unit_price' => 'ühiku hind',
            'item_cost' => 'kulu', 'item_note' => 'märkus',
        ]);

        $quantity = (int) $data['item_quantity'];
        $values = [
            'name' => $data['item_name'],
            'quantity' => $quantity,
            'total_price' => round((float) $data['item_unit_price'] * $quantity, 2),
            'cost' => $data['item_cost'] === null || $data['item_cost'] === '' ? 0 : round((float) $data['item_cost'], 2),
            'materials' => $data['item_note'] ?: null,
        ];

        // Ühiku hind jääb täpselt alles (kokku / kogus võib ümardamisel muutuda)
        $values['calculation'] = ['manual' => true, 'unit_price' => round((float) $data['item_unit_price'], 4)];

        if ($this->editingItemId) {
            $this->findItem($this->editingItemId)->update($values);
        } else {
            $this->order->items()->create($values + [
                'sort' => (int) $this->order->items()->max('sort') + 1,
            ]);
        }

        Flux::modal('item-form')->close();
        Flux::toast(variant: 'success', text: $this->editingItemId ? 'Rida salvestatud.' : 'Rida lisatud.');
        $this->reset(['editingItemId', 'item_manual']);
        unset($this->items);
    }

    /** Prinditud tükkide arv: −1 / +1 nupud või otse sisestatud arv. */
    public function setPrinted(int $id, mixed $value): void
    {
        $item = $this->findItem($id);
        $printed = max(0, min($item->partsTotal(), (int) $value));
        $item->update(['printed_quantity' => $printed]);

        // Esimene prinditud tükk: kinnitatud tellimus on nüüd printimisel
        if ($printed > 0 && $this->order->status === OrderStatus::Confirmed) {
            $this->order->update(['status' => OrderStatus::Printing]);
            $this->status = OrderStatus::Printing->value;
        }

        $this->order->unsetRelation('items');
        unset($this->items);

        $progress = $this->order->progress();
        if ($progress['total'] > 0 && $progress['done'] >= $progress['total'] && $this->order->status === OrderStatus::Printing) {
            Flux::toast(variant: 'success', text: 'Kõik detailid on prinditud. Märgi tellimus valmis, kui järeltöötlus on tehtud.');
        }
    }

    public function addPrinted(int $id, int $delta): void
    {
        $item = $this->findItem($id);
        $this->setPrinted($id, $item->printed_quantity + max(-1000, min(1000, $delta)));
    }

    /** Kõik detailid prinditud ja tellimus valmis. */
    public function markReady(): void
    {
        $this->order->update(['status' => OrderStatus::Ready]);
        $this->status = OrderStatus::Ready->value;
        Flux::toast(variant: 'success', text: 'Tellimus on valmis.');
    }

    public function deleteItem(int $id): void
    {
        $this->findItem($id)->delete();
        unset($this->items);
        Flux::toast(text: 'Detail eemaldatud.');
    }

    public function createQuote(): void
    {
        $data = $this->validate([
            'quote_valid_days' => ['required', 'integer', Rule::in(Quote::VALIDITY_DAYS)],
            'quote_language' => ['required', 'in:et,en'],
            'quote_lead_time' => ['nullable', 'string', 'max:100'],
            'quote_delivery' => ['nullable', Rule::enum(DeliveryMethod::class)],
            'quote_note' => ['nullable', 'string', 'max:2000'],
        ], attributes: [
            'quote_valid_days' => 'kehtivus', 'quote_lead_time' => 'valmimisaeg', 'quote_note' => 'märkus',
        ]);

        try {
            $quote = QuoteBuilder::create(
                order: $this->order,
                validDays: (int) $data['quote_valid_days'],
                language: $data['quote_language'],
                leadTime: $data['quote_lead_time'],
                delivery: DeliveryMethod::tryFrom((string) $data['quote_delivery']),
                note: $data['quote_note'],
                userId: auth()->id(),
            );
        } catch (\InvalidArgumentException $e) {
            $this->addError('quote', $e->getMessage());

            return;
        }

        $this->order->refresh();
        $this->status = $this->order->status->value;
        unset($this->quotes);

        Flux::toast(variant: 'success', text: "Pakkumine {$quote->number} koostatud.");
        $this->dispatch('open-pdf', url: route('quotes.pdf', $quote));
    }

    private function findItem(?int $id): OrderItem
    {
        return $this->order->items()->whereKey($id)->firstOrFail();
    }

    private function fillForm(): void
    {
        $o = $this->order;
        $this->status = $o->status->value;
        $this->title = $o->title;
        $this->description = (string) $o->description;
        $this->source = $o->source->value;
        $this->received_at = $o->received_at->toDateString();
        $this->due_date = (string) $o->due_date?->toDateString();
        $this->delivery_method = (string) $o->delivery_method?->value;
        $this->notes = (string) $o->notes;
    }
}; ?>

@php
    $eur = fn ($v) => \App\Support\Format::eur($v);
    $fmt = fn ($v, $d = 2) => \App\Support\Format::number($v, $d);
    $items = $this->items;
    $itemsTotal = (float) $items->sum('total_price');
    $shipping = $order->shipping();
    $total = $itemsTotal + $shipping;
    $cost = (float) $items->sum('cost');
    $customer = $order->customer;
    $hours = fn (int $minutes) => intdiv($minutes, 60).' h '.($minutes % 60).' min';
    $order->setRelation('items', $items);
    $progress = $order->progress();
@endphp

<section class="w-full" x-on:open-pdf.window="window.open($event.detail.url, '_blank')">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('orders.index') }}" wire:navigate class="text-sm text-pc-muted hover:text-black">Tellimused</a>
            <h1 class="mt-1 font-heading text-2xl font-bold tracking-tight text-black">
                {{ $order->number }} <span class="font-semibold text-zinc-700">{{ $order->title }}</span>
            </h1>
            <p class="mt-1 text-sm text-zinc-700">
                {{ $customer->name }}@if ($customer->contact_person), {{ $customer->contact_person }}@endif
                @if ($customer->email)
                    <a href="mailto:{{ $customer->email }}" class="ms-2 underline decoration-pc-rule underline-offset-4 hover:decoration-black">{{ $customer->email }}</a>
                @endif
                @if ($customer->phone)<span class="ms-2">{{ $customer->phone }}</span>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($items->isNotEmpty())
                <flux:button icon="printer" :href="route('orders.delivery-note', $order)" target="_blank">Saateleht</flux:button>
            @endif
            <span class="ms-2 inline-block size-2.5 rounded-full {{ $order->status->dotClass() }}"></span>
            <flux:select wire:model.live="status" class="w-56" aria-label="Staatus">
                @foreach (\App\Enums\OrderStatus::cases() as $case)
                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    @if (session('status'))
        <p class="mb-6 border-l-2 border-pc-700 bg-white px-4 py-2 text-sm text-black">{{ session('status') }}</p>
    @endif

    <div class="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_minmax(22rem,0.6fr)]">
        <div class="space-y-8">
            {{-- Detailid --}}
            <div class="pc-sheet">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-pc-rule/70 px-5 py-3">
                    <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-1">
                        <h2 class="font-heading text-base font-semibold text-black">Detailid</h2>
                        @if ($progress['total'] > 0)
                            <span class="flex items-center gap-2 text-sm text-zinc-700">
                                Prinditud <span class="tabular-nums text-black">{{ $progress['done'] }} / {{ $progress['total'] }} tk</span>
                                <x-progress-bar :done="$progress['done']" :total="$progress['total']" class="w-32" />
                            </span>
                            @if ($progress['done'] >= $progress['total'] && in_array($order->status, [\App\Enums\OrderStatus::Confirmed, \App\Enums\OrderStatus::Printing], true))
                                <flux:button size="sm" variant="primary" icon="check" wire:click="markReady">Märgi valmis</flux:button>
                            @endif
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" icon="plus" wire:click="addManualItem">Lisa käsitsi</flux:button>
                        <flux:button size="sm" icon="calculator" :href="route('calculator.index', ['tellimus' => $order->id])" wire:navigate>Lisa detail kalkulaatoriga</flux:button>
                        @if ($order->wall_letters)
                            <flux:button size="sm" icon="sparkles" :href="route('wall-letters.index', ['tellimus' => $order->id])" wire:navigate>Ava seinatähtede generaatoris</flux:button>
                        @endif
                    </div>
                </div>

                @if ($items->isEmpty())
                    <p class="px-5 py-6 text-sm text-pc-muted">Detaile pole veel. Arvuta hind kalkulaatoris või lisa rida käsitsi (nimetus, kogus ja hind).</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm tabular-nums">
                            <thead>
                                <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                                    <th class="px-5 py-2 font-medium">Nimetus</th>
                                    <th class="px-3 py-2 font-medium">Printer</th>
                                    <th class="px-3 py-2 text-right font-medium">Kogus</th>
                                    <th class="px-3 py-2 font-medium">Prinditud</th>
                                    <th class="px-3 py-2 text-right font-medium">Printimine</th>
                                    <th class="px-3 py-2 text-right font-medium">Kulu</th>
                                    <th class="px-3 py-2 text-right font-medium">Hind</th>
                                    <th class="px-3 py-2 text-right font-medium">Marginaal</th>
                                    <th class="px-3 py-2 text-right font-medium" title="Tegeliku tööaja ja ebaõnnestunud katsete järgi">Tegelik</th>
                                    <th class="px-5 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-pc-rule/50">
                                @foreach ($items as $item)
                                    @php($actual = $item->actualMargin())
                                    <tr wire:key="item-{{ $item->id }}">
                                        <td class="px-5 py-2">
                                            <span class="text-black">{{ $item->name }}</span>
                                            @if ($item->isManual())
                                                <span class="block text-xs text-pc-muted">{{ $item->materials ? $item->materials.', ' : '' }}käsitsi, {{ $eur($item->unitPrice()) }}/tk</span>
                                            @elseif ($item->materials)
                                                <span class="block text-xs text-pc-muted">{{ $item->materials }}, {{ $fmt($item->grams, 0) }} g</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-zinc-700">{{ $item->printer?->name ?? '–' }}</td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap">
                                            {{ $item->quantity }} tk
                                            @if ($item->parts_per_unit > 1)
                                                <span class="block text-xs text-pc-muted">{{ $item->parts_per_unit }} detaili tükis</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            @if ($item->isManual())
                                                <span class="text-pc-muted">–</span>
                                            @else
                                            <div class="flex items-center gap-1">
                                                <button type="button" wire:click="addPrinted({{ $item->id }}, -1)" @disabled($item->printedCount() <= 0) class="flex size-8 items-center justify-center rounded-md border border-pc-rule text-zinc-700 hover:border-zinc-400 hover:text-black disabled:opacity-40" aria-label="Üks vähem prinditud">&minus;</button>
                                                <input type="number" min="0" max="{{ $item->partsTotal() }}" value="{{ $item->printedCount() }}" wire:key="printed-{{ $item->id }}-{{ $item->printed_quantity }}"
                                                    wire:change="setPrinted({{ $item->id }}, $event.target.value)" x-on:keydown.enter.prevent="$event.target.blur()"
                                                    class="h-8 w-14 rounded-md border border-pc-rule px-1.5 text-right text-sm tabular-nums" aria-label="Prinditud tükke ({{ $item->name }})">
                                                <span class="text-xs text-pc-muted">/ {{ $item->partsTotal() }}</span>
                                                <button type="button" wire:click="addPrinted({{ $item->id }}, 1)" @disabled($item->printedCount() >= $item->partsTotal()) class="flex size-8 items-center justify-center rounded-md border border-pc-rule text-zinc-700 hover:border-zinc-400 hover:text-black disabled:opacity-40" aria-label="Üks juurde prinditud">+</button>
                                            </div>
                                            <x-progress-bar :done="$item->printedCount()" :total="$item->partsTotal()" class="mt-1 w-full" />
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap text-zinc-700">{{ $hours($item->print_minutes) }}</td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap text-zinc-700">{{ $eur($item->cost) }}</td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap text-black">{{ $eur($item->total_price) }}</td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap text-zinc-700">{{ $item->margin() === null ? '–' : $fmt($item->margin(), 0).' %' }}</td>
                                        <td @class(['px-3 py-2 text-right whitespace-nowrap', 'text-pc-muted' => $actual === null, 'text-red-700' => $actual !== null && $actual < 20, 'text-zinc-700' => $actual !== null && $actual >= 20])>
                                            {{ $actual === null ? '–' : $fmt($actual, 0).' %' }}
                                        </td>
                                        <td class="px-5 py-2 text-right whitespace-nowrap">
                                            <flux:dropdown align="end">
                                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Tegevused" />
                                                <flux:menu>
                                                    @if ($item->isManual())
                                                        <flux:menu.item icon="pencil-square" wire:click="editItem({{ $item->id }})">Muuda</flux:menu.item>
                                                    @else
                                                        <flux:menu.item icon="pencil-square" wire:click="editItem({{ $item->id }})">Muuda ja märgi tegelik töö</flux:menu.item>
                                                        <flux:menu.item icon="calculator" :href="route('calculator.index', ['tellimus' => $order->id, 'detail' => $item->id])" wire:navigate>Arvuta uuesti</flux:menu.item>
                                                    @endif
                                                    <flux:menu.separator />
                                                    <flux:menu.item icon="trash" variant="danger" wire:click="deleteItem({{ $item->id }})" wire:confirm="Eemaldada detail „{{ $item->name }}“?">Eemalda</flux:menu.item>
                                                </flux:menu>
                                            </flux:dropdown>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                @if ($shipping > 0)
                                    <tr class="border-t border-pc-rule">
                                        <td class="px-5 py-2 text-zinc-700" colspan="6">Transport{{ $order->delivery_method ? ' ('.mb_strtolower($order->delivery_method->label()).')' : '' }} <span class="text-xs text-pc-muted">muuda allpool pakkumise juures</span></td>
                                        <td class="px-3 py-2 text-right text-black">{{ $eur($shipping) }}</td>
                                        <td colspan="3"></td>
                                    </tr>
                                @endif
                                <tr class="border-t border-pc-rule font-semibold">
                                    <td class="px-5 py-2 text-black" colspan="5">Kokku, km-ta</td>
                                    <td class="px-3 py-2 text-right text-zinc-700">{{ $eur($cost) }}</td>
                                    <td class="px-3 py-2 text-right text-black">{{ $eur($total) }}</td>
                                    <td class="px-3 py-2 text-right text-zinc-700">{{ $itemsTotal > 0 ? $fmt((1 - $cost / $itemsTotal) * 100, 0).' %' : '–' }}</td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Pakkumine --}}
            <div class="pc-sheet">
                <div class="border-b border-pc-rule/70 px-5 py-3">
                    <h2 class="font-heading text-base font-semibold text-black">Hinnapakkumine</h2>
                </div>

                <form wire:submit="createQuote" class="space-y-4 p-5">
                    <div class="grid gap-4 md:grid-cols-[auto_10rem_minmax(0,1fr)_minmax(0,1fr)_9rem] md:items-end">
                        <flux:radio.group wire:model="quote_valid_days" label="Kehtib" variant="segmented">
                            @foreach (\App\Models\Quote::VALIDITY_DAYS as $days)
                                <flux:radio :value="$days" :label="$days.' päeva'" />
                            @endforeach
                        </flux:radio.group>
                        <flux:select wire:model="quote_language" label="Keel">
                            <flux:select.option value="et">Eesti</flux:select.option>
                            <flux:select.option value="en">Inglise</flux:select.option>
                        </flux:select>
                        <flux:input wire:model="quote_lead_time" label="Valmimisaeg" placeholder="näiteks 5 tööpäeva" />
                        <flux:select wire:model="quote_delivery" label="Tarneviis" placeholder="Ei näita">
                            @foreach (\App\Enums\DeliveryMethod::cases() as $case)
                                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model.blur="quote_shipping" label="Transport, €" type="number" step="0.01" min="0" placeholder="0" />
                    </div>
                    @error('quote_shipping') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    <p class="text-xs text-pc-muted">Transport on pakkumisel eraldi real detailide all ja läheb summa sisse. Detailiks seda lisada ei ole vaja.</p>
                    <flux:textarea wire:model="quote_note" label="Märkus pakkumisel" rows="2" placeholder="Jääb PDF-il hinnatabeli alla" />
                    @error('quote') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    <div class="flex items-center justify-between gap-4">
                        <p class="text-sm text-pc-muted">PDF võtab read ja hinnad praeguste detailide järgi. Ettevõtte andmed tulevad hinnaparameetritest.</p>
                        <flux:button type="submit" variant="primary" icon="document-text" :disabled="$items->isEmpty()">Koosta PDF</flux:button>
                    </div>
                </form>

                @if ($this->quotes->isNotEmpty())
                    <table class="w-full border-t border-pc-rule/70 text-sm tabular-nums">
                        <thead>
                            <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                                <th class="px-5 py-2 font-medium">Pakkumine</th>
                                <th class="px-3 py-2 font-medium">Kuupäev</th>
                                <th class="px-3 py-2 font-medium">Kehtib kuni</th>
                                <th class="px-3 py-2 font-medium">Keel</th>
                                <th class="px-5 py-2 text-right font-medium">Summa</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-pc-rule/50">
                            @foreach ($this->quotes as $quote)
                                <tr wire:key="quote-{{ $quote->id }}">
                                    <td class="px-5 py-2">
                                        <a href="{{ route('quotes.pdf', $quote) }}" target="_blank" class="text-black underline decoration-pc-rule underline-offset-4 hover:decoration-black">{{ $quote->number }}</a>
                                    </td>
                                    <td class="px-3 py-2 text-zinc-700">{{ $quote->issued_at->format('d.m.Y') }}</td>
                                    <td @class(['px-3 py-2', 'text-pc-muted line-through' => $quote->valid_until->endOfDay()->isPast(), 'text-zinc-700' => ! $quote->valid_until->endOfDay()->isPast()])>{{ $quote->valid_until->format('d.m.Y') }}</td>
                                    <td class="px-3 py-2 text-zinc-700">{{ strtoupper($quote->language) }}</td>
                                    <td class="px-5 py-2 text-right text-black">{{ $eur($quote->total) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

        {{-- Tellimuse andmed --}}
        <form wire:submit="save" class="pc-sheet space-y-4 p-5">
            <h2 class="font-heading text-base font-semibold text-black">Tellimuse andmed</h2>

            <flux:input wire:model="title" label="Pealkiri" />
            <flux:textarea wire:model="description" label="Kirjeldus" rows="3" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="source" label="Kust tuli">
                    @foreach (\App\Enums\OrderSource::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="received_at" label="Saabus" type="date" />
                <flux:input wire:model="due_date" label="Tähtaeg" type="date" />
                <flux:select wire:model="delivery_method" label="Tarneviis" placeholder="Pole teada">
                    @foreach (\App\Enums\DeliveryMethod::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:textarea wire:model="notes" label="Sisemised märkused" rows="3" />

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary">Salvesta</flux:button>
            </div>
        </form>
    </div>

    <flux:modal name="item-form" class="w-full md:w-[30rem]">
        <form wire:submit="saveItem" class="space-y-5">
            <flux:heading size="lg">{{ $item_manual ? ($editingItemId ? 'Muuda rida' : 'Lisa rida käsitsi') : 'Detail' }}</flux:heading>
            <flux:input wire:model="item_name" label="Nimetus pakkumisel" placeholder="{{ $item_manual ? 'nt 3D-modelleerimine, kinnitusklamber' : '' }}" />
            @if ($item_manual)
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model.live.debounce.300ms="item_quantity" label="Kogus, tk" type="number" step="1" min="1" />
                    <flux:input wire:model.live.debounce.300ms="item_unit_price" label="Ühiku hind km-ta, €" type="number" step="0.01" min="0" />
                </div>
                @if (is_numeric($item_quantity) && is_numeric($item_unit_price))
                    <p class="-mt-2 text-sm text-zinc-700">Kokku km-ta: <span class="font-medium tabular-nums text-black">{{ \App\Support\Format::eur((int) $item_quantity * (float) $item_unit_price) }}</span></p>
                @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="item_cost" label="Kulu kokku, €" type="number" step="0.01" min="0" description="Valikuline, marginaali jaoks" />
                    <flux:input wire:model="item_note" label="Märkus" description="Valikuline, nt materjal (pakkumisele ei lähe)" />
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="item_quantity" label="Kogus kliendile, tk" type="number" step="1" min="1" description="Komplekt on 1 tk" />
                    <flux:input wire:model="item_parts" label="Detaile ühes tükis" type="number" step="1" min="1" description="Mitu detaili prinditakse ühe tüki jaoks" />
                </div>
                <p class="-mt-2 text-xs text-pc-muted">Hind jääb samaks. Muutub ainult tükihind pakkumisel ja prinditud detailide arv.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="item_actual_labor" label="Tegelik tööaeg, min" type="number" step="1" min="0" description="Seadistus ja järeltöötlus kokku" />
                    <flux:input wire:model="item_failed" label="Ebaõnnestunud plaate" type="number" step="1" min="0" description="Iga katse lisab ühe plaadi materjali ja masinaaja" />
                </div>
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Tühista</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvesta</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
