<?php

use App\Models\Customer;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Kliendid')] class extends Component {
    public string $search = '';

    public ?int $editingId = null;
    public bool $is_company = false;
    public string $name = '';
    public string $reg_code = '';
    public string $contact_person = '';
    public string $email = '';
    public string $phone = '';
    public string $address = '';
    public string $language = 'et';
    public string $notes = '';

    #[Computed]
    public function customers()
    {
        $term = trim($this->search);

        return Customer::query()
            ->withCount('orders')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('contact_person', 'like', "%{$term}%")))
            ->orderBy('name')
            ->limit(200)
            ->get();
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('customer-form')->show();
    }

    public function edit(int $id): void
    {
        $customer = Customer::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $customer->id;
        $this->is_company = $customer->is_company;
        foreach (['name', 'reg_code', 'contact_person', 'email', 'phone', 'address', 'language', 'notes'] as $field) {
            $this->{$field} = (string) $customer->{$field};
        }

        Flux::modal('customer-form')->show();
    }

    public function save(): void
    {
        $data = $this->validate([
            'is_company' => ['boolean'],
            'name' => ['required', 'string', 'max:150'],
            'reg_code' => ['nullable', 'string', 'max:30'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'language' => ['required', 'in:et,en'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], attributes: [
            'name' => 'nimi', 'reg_code' => 'registrikood', 'contact_person' => 'kontaktisik',
            'email' => 'e-post', 'phone' => 'telefon', 'address' => 'aadress', 'notes' => 'märkused',
        ]);

        foreach ($data as $key => $value) {
            if ($value === '') {
                $data[$key] = null;
            }
        }

        if ($this->editingId) {
            Customer::findOrFail($this->editingId)->update($data);
        } else {
            Customer::create($data);
        }

        Flux::modal('customer-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? 'Klient salvestatud.' : 'Klient lisatud.');
        $this->resetForm();
        unset($this->customers);
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'is_company', 'name', 'reg_code', 'contact_person', 'email', 'phone', 'address', 'language', 'notes']);
    }
}; ?>

<section class="w-full">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <h1 class="font-heading text-2xl font-bold tracking-tight text-black">Kliendid</h1>
        <div class="flex items-center gap-3">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Otsi nime või e-posti järgi" icon="magnifying-glass" class="w-72" />
            <flux:button variant="primary" icon="plus" wire:click="create">Lisa klient</flux:button>
        </div>
    </div>

    <div class="pc-sheet overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                    <th class="px-4 py-2 font-medium">Nimi</th>
                    <th class="px-4 py-2 font-medium">Kontakt</th>
                    <th class="px-4 py-2 font-medium">E-post</th>
                    <th class="px-4 py-2 font-medium">Telefon</th>
                    <th class="px-4 py-2 font-medium">Keel</th>
                    <th class="px-4 py-2 text-right font-medium">Tellimusi</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-pc-rule/60">
                @forelse ($this->customers as $customer)
                    <tr wire:key="customer-{{ $customer->id }}">
                        <td class="px-4 py-2 text-black">
                            {{ $customer->name }}
                            @if ($customer->is_company && $customer->reg_code)
                                <span class="ms-1 text-pc-muted">{{ $customer->reg_code }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-zinc-700">{{ $customer->contact_person ?? '–' }}</td>
                        <td class="px-4 py-2 text-zinc-700">{{ $customer->email ?? '–' }}</td>
                        <td class="px-4 py-2 text-zinc-700">{{ $customer->phone ?? '–' }}</td>
                        <td class="px-4 py-2 text-zinc-700">{{ strtoupper($customer->language) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            @if ($customer->orders_count)
                                <a href="{{ route('orders.index', ['klient' => $customer->id]) }}" wire:navigate class="underline decoration-pc-rule underline-offset-4 hover:decoration-black">{{ $customer->orders_count }}</a>
                            @else
                                <span class="text-pc-muted">0</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right">
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $customer->id }})">Muuda</flux:button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-pc-muted">
                            {{ $search === '' ? 'Kliente pole veel. Klient lisandub ka uue tellimuse tegemisel.' : 'Otsingule vastavat klienti ei leitud.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <flux:modal name="customer-form" class="w-full md:w-[36rem]">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Muuda klienti' : 'Lisa klient' }}</flux:heading>

            <flux:checkbox wire:model.live="is_company" label="Ettevõte" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" :label="$is_company ? 'Ettevõtte nimi' : 'Nimi'" required />
                @if ($is_company)
                    <flux:input wire:model="reg_code" label="Registrikood" />
                @endif
            </div>

            @if ($is_company)
                <flux:input wire:model="contact_person" label="Kontaktisik" />
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="email" label="E-post" type="email" />
                <flux:input wire:model="phone" label="Telefon" />
            </div>

            <flux:input wire:model="address" label="Aadress" />

            <flux:select wire:model="language" label="Pakkumise keel">
                <flux:select.option value="et">Eesti</flux:select.option>
                <flux:select.option value="en">Inglise</flux:select.option>
            </flux:select>

            <flux:textarea wire:model="notes" label="Märkused" rows="2" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Tühista</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvesta</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
