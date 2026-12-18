<?php

use App\Enums\DeliveryMethod;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Tellimused')] class extends Component {
    #[Url(as: 'staatus')]
    public string $status = 'avatud';

    #[Url(as: 'klient')]
    public ?int $customer = null;

    #[Url(as: 'otsi')]
    public string $search = '';

    // Uue tellimuse vorm
    public string $customer_mode = 'olemas';
    public ?int $customer_id = null;
    public bool $new_is_company = false;
    public string $new_name = '';
    public string $new_reg_code = '';
    public string $new_email = '';
    public string $new_phone = '';
    public string $new_language = 'et';
    public string $title = '';
    public string $description = '';
    public string $source = 'email';
    public string $received_at = '';
    public string $due_date = '';
    public string $delivery_method = '';

    #[Computed]
    public function orders()
    {
        $term = trim($this->search);

        return Order::query()
            ->with(['customer', 'items'])
            ->when($this->status === 'avatud', fn ($q) => $q->open())
            ->when(OrderStatus::tryFrom($this->status), fn ($q, $status) => $q->where('status', $status))
            ->when($this->customer, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$term}%")
                ->orWhere('title', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($q) => $q->where('name', 'like', "%{$term}%"))))
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(300)
            ->get();
    }

    #[Computed]
    public function customers()
    {
        return Customer::orderBy('name')->get(['id', 'name', 'email']);
    }

    #[Computed]
    public function filterCustomer(): ?Customer
    {
        return $this->customer ? Customer::find($this->customer) : null;
    }

    public function create(): void
    {
        $this->resetValidation();
        $this->reset([
            'customer_id', 'new_is_company', 'new_name', 'new_reg_code', 'new_email', 'new_phone', 'new_language',
            'title', 'description', 'source', 'due_date', 'delivery_method',
        ]);
        $this->customer_mode = $this->customers->isEmpty() ? 'uus' : 'olemas';
        $this->received_at = now()->toDateString();

        Flux::modal('order-form')->show();
    }

    public function save(): void
    {
        $newCustomer = $this->customer_mode === 'uus';

        $data = $this->validate([
            'customer_id' => [Rule::requiredIf(! $newCustomer), 'nullable', 'exists:customers,id'],
            'new_name' => [Rule::requiredIf($newCustomer), 'nullable', 'string', 'max:150'],
            'new_reg_code' => ['nullable', 'string', 'max:30'],
            'new_email' => ['nullable', 'email', 'max:150'],
            'new_phone' => ['nullable', 'string', 'max:50'],
            'new_language' => ['required', 'in:et,en'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'source' => ['required', Rule::enum(OrderSource::class)],
            'received_at' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'delivery_method' => ['nullable', Rule::enum(DeliveryMethod::class)],
        ], attributes: [
            'customer_id' => 'klient', 'new_name' => 'kliendi nimi', 'new_email' => 'e-post',
            'title' => 'pealkiri', 'received_at' => 'saabumise kuupäev', 'due_date' => 'tähtaeg',
        ]);

        $order = DB::transaction(function () use ($data, $newCustomer) {
            $customerId = $data['customer_id'];

            if ($newCustomer) {
                $customerId = Customer::create([
                    'is_company' => $this->new_is_company,
                    'name' => $data['new_name'],
                    'reg_code' => $data['new_reg_code'] ?: null,
                    'email' => $data['new_email'] ?: null,
                    'phone' => $data['new_phone'] ?: null,
                    'language' => $data['new_language'],
                ])->id;
            }

            return Order::createWithNumber([
                'customer_id' => $customerId,
                'title' => $data['title'],
                'description' => $data['description'] ?: null,
                'source' => $data['source'],
                'received_at' => $data['received_at'],
                'due_date' => $data['due_date'] ?: null,
                'delivery_method' => $data['delivery_method'] ?: null,
            ]);
        });

        $this->redirectRoute('orders.show', $order, navigate: true);
    }
}; ?>

@php
    $eur = fn ($v) => \App\Support\Format::eur($v);
@endphp

<section class="w-full">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="font-heading text-2xl font-bold tracking-tight text-black">Tellimused</h1>
            @if ($this->filterCustomer)
                <p class="mt-1 text-sm text-zinc-700">
                    Klient {{ $this->filterCustomer->name }}
                    <button type="button" wire:click="$set('customer', null)" class="ms-2 text-pc-muted underline underline-offset-4 hover:text-black">Näita kõiki</button>
                </p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <flux:select wire:model.live="status" class="w-48">
                <flux:select.option value="avatud">Avatud</flux:select.option>
                <flux:select.option value="koik">Kõik</flux:select.option>
                @foreach (\App\Enums\OrderStatus::cases() as $case)
                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Number, klient või pealkiri" icon="magnifying-glass" class="w-64" />
            <flux:button variant="primary" icon="plus" wire:click="create">Uus tellimus</flux:button>
        </div>
    </div>

    <div class="pc-sheet overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                    <th class="px-4 py-2 font-medium">Number</th>
                    <th class="px-4 py-2 font-medium">Klient</th>
                    <th class="px-4 py-2 font-medium">Pealkiri</th>
                    <th class="px-4 py-2 font-medium">Staatus</th>
                    <th class="px-4 py-2 font-medium">Saabus</th>
                    <th class="px-4 py-2 font-medium">Tähtaeg</th>
                    <th class="px-4 py-2 text-right font-medium">Summa</th>
                    <th class="px-4 py-2 font-medium">Prinditud</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-pc-rule/60">
                @forelse ($this->orders as $order)
                    <tr wire:key="order-{{ $order->id }}" class="hover:bg-pc-canvas/60">
                        <td class="px-4 py-2 whitespace-nowrap">
                            <a href="{{ route('orders.show', $order) }}" wire:navigate class="font-medium text-black underline decoration-pc-rule underline-offset-4 hover:decoration-black">{{ $order->number }}</a>
                        </td>
                        <td class="px-4 py-2 text-zinc-700">{{ $order->customer->name }}</td>
                        <td class="max-w-[28rem] truncate px-4 py-2 text-zinc-700">{{ $order->title }}</td>
                        <td class="px-4 py-2 whitespace-nowrap text-zinc-700">
                            <span class="me-1.5 inline-block size-2 rounded-full {{ $order->status->dotClass() }}"></span>{{ $order->status->label() }}
                            @if ($order->isUnanswered())
                                <span class="ms-1 text-amber-800">vastamata</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 whitespace-nowrap text-zinc-700 tabular-nums">{{ $order->received_at->format('d.m.Y') }}</td>
                        <td @class(['px-4 py-2 whitespace-nowrap tabular-nums', 'font-medium text-red-700' => $order->isOverdue(), 'text-zinc-700' => ! $order->isOverdue()])>
                            {{ $order->due_date?->format('d.m.Y') ?? '–' }}
                        </td>
                        <td class="px-4 py-2 text-right whitespace-nowrap text-black tabular-nums">{{ $order->items->isEmpty() ? '–' : $eur($order->total()) }}</td>
                        <td class="px-4 py-2 whitespace-nowrap">
                            @php $progress = $order->progress(); @endphp
                            @if ($progress['total'] > 0)
                                <span class="flex items-center gap-2">
                                    <span class="text-xs tabular-nums text-zinc-700">{{ $progress['done'] }}/{{ $progress['total'] }}</span>
                                    <x-progress-bar :done="$progress['done']" :total="$progress['total']" class="w-28" />
                                </span>
                            @else
                                <span class="text-pc-muted">–</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-6 text-pc-muted">
                            @if ($search !== '' || $customer || $status !== 'avatud')
                                Valikule vastavaid tellimusi pole.
                            @else
                                Avatud tellimusi pole. Uus päring või tellimus lisatakse nupuga „Uus tellimus“.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <flux:modal name="order-form" class="w-full md:w-[40rem]">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">Uus tellimus</flux:heading>

            <div class="space-y-3">
                <flux:radio.group wire:model.live="customer_mode" label="Klient" variant="segmented">
                    <flux:radio value="olemas" label="Olemasolev" />
                    <flux:radio value="uus" label="Uus klient" />
                </flux:radio.group>

                @if ($customer_mode === 'olemas')
                    <flux:select wire:model="customer_id" placeholder="Vali klient">
                        @foreach ($this->customers as $c)
                            <flux:select.option :value="$c->id">{{ $c->name }}{{ $c->email ? ' ('.$c->email.')' : '' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @error('customer_id') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                @else
                    <flux:checkbox wire:model.live="new_is_company" label="Ettevõte" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="new_name" :label="$new_is_company ? 'Ettevõtte nimi' : 'Nimi'" />
                        @if ($new_is_company)
                            <flux:input wire:model="new_reg_code" label="Registrikood" />
                        @endif
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:input wire:model="new_email" label="E-post" type="email" />
                        <flux:input wire:model="new_phone" label="Telefon" />
                        <flux:select wire:model="new_language" label="Pakkumise keel">
                            <flux:select.option value="et">Eesti</flux:select.option>
                            <flux:select.option value="en">Inglise</flux:select.option>
                        </flux:select>
                    </div>
                @endif
            </div>

            <flux:input wire:model="title" label="Pealkiri" placeholder="näiteks Kaablihoidikud, 75 tk" />
            <flux:textarea wire:model="description" label="Kirjeldus" rows="3" placeholder="Mida klient soovib, mõõdud, värv, viide failidele" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="source" label="Kust tuli">
                    @foreach (\App\Enums\OrderSource::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="received_at" label="Saabus" type="date" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="due_date" label="Tähtaeg" type="date" />
                <flux:select wire:model="delivery_method" label="Tarneviis" placeholder="Pole veel teada">
                    @foreach (\App\Enums\DeliveryMethod::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Tühista</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Loo tellimus</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
