<?php

use App\Models\PricingSetting;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Hinnaparameetrid')] class extends Component {
    public string $waste_factor = '';
    public string $labor_rate = '';
    public string $modeling_rate = '';
    public string $electricity_price = '';
    public string $buffer_factor = '';
    public string $setup_minutes = '';
    public string $quote_validity_days = '';
    public string $company_name = '';
    public string $company_reg_code = '';
    public string $company_address = '';
    public string $company_email = '';
    public string $company_phone = '';
    public string $company_bank_account = '';

    public function mount(): void
    {
        $setting = PricingSetting::current();

        foreach ($this->fields() as $field) {
            $this->{$field} = (string) $setting->{$field};
        }

        if (! in_array((int) $this->quote_validity_days, [3, 7, 14], true)) {
            $this->quote_validity_days = '14';
        }
    }

    public function save(): void
    {
        $data = $this->validate([
            'waste_factor' => ['required', 'numeric', 'min:1', 'max:3'],
            'labor_rate' => ['required', 'numeric', 'min:0', 'max:1000'],
            'modeling_rate' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'electricity_price' => ['required', 'numeric', 'min:0', 'max:10'],
            'buffer_factor' => ['required', 'numeric', 'min:1', 'max:5'],
            'setup_minutes' => ['required', 'numeric', 'min:0', 'max:600'],
            'quote_validity_days' => ['required', 'integer', 'in:3,7,14'],
            'company_name' => ['nullable', 'string', 'max:150'],
            'company_reg_code' => ['nullable', 'string', 'max:30'],
            'company_address' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:150'],
            'company_phone' => ['nullable', 'string', 'max:50'],
            'company_bank_account' => ['nullable', 'string', 'max:50'],
        ], attributes: [
            'waste_factor' => 'raiskamistegur',
            'labor_rate' => 'töö tunnihind',
            'modeling_rate' => 'modelleerimise tunnihind',
            'electricity_price' => 'elektri hind',
            'buffer_factor' => 'puhvertegur',
            'setup_minutes' => 'seadistusaeg',
            'quote_validity_days' => 'pakkumise kehtivus',
            'company_name' => 'ettevõtte nimi',
            'company_reg_code' => 'registrikood',
            'company_address' => 'aadress',
            'company_email' => 'e-post',
            'company_phone' => 'telefon',
            'company_bank_account' => 'pangakonto',
        ]);

        foreach ($data as $key => $value) {
            if ($value === '') {
                $data[$key] = null;
            }
        }

        PricingSetting::current()->update($data);

        Flux::toast(variant: 'success', text: 'Hinnaparameetrid salvestatud.');
    }

    /**
     * @return list<string>
     */
    private function fields(): array
    {
        return [
            'waste_factor', 'labor_rate', 'modeling_rate', 'electricity_price', 'buffer_factor',
            'setup_minutes', 'quote_validity_days', 'company_name', 'company_reg_code',
            'company_address', 'company_email', 'company_phone', 'company_bank_account',
        ];
    }
}; ?>

<section class="w-full max-w-3xl">
    <div class="mb-6">
        <flux:heading size="xl" level="1">Hinnaparameetrid</flux:heading>
        <flux:subheading>Need väärtused lähevad iga kalkulatsiooni. Hinnad on ilma käibemaksuta.</flux:subheading>
    </div>

    <form wire:submit="save" class="space-y-8">
        <div class="space-y-4">
            <flux:heading size="lg">Arvutus</flux:heading>

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="labor_rate" label="Töö tunnihind (€/h)" type="number" step="0.01" min="0" />
                <flux:input wire:model="modeling_rate" label="Modelleerimise tunnihind (€/h)" type="number" step="0.01" min="0" />
                <flux:input wire:model="setup_minutes" label="Seadistusaeg plaadi kohta (min)" type="number" step="0.5" min="0" />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="waste_factor" label="Raiskamistegur" type="number" step="0.01" min="1" description="1,10 = 10% materjali lisaks" />
                <flux:input wire:model="electricity_price" label="Elektri hind (€/kWh)" type="number" step="0.001" min="0" />
                <flux:input wire:model="buffer_factor" label="Printeri puhvertegur" type="number" step="0.01" min="1" description="Ootamatud kulud printeri tunnihinnas" />
            </div>
        </div>

        <flux:separator variant="subtle" />

        <div class="space-y-4">
            <flux:heading size="lg">Pakkumine</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="company_name" label="Ettevõtte nimi" />
                <flux:input wire:model="company_reg_code" label="Registrikood" />
            </div>

            <flux:input wire:model="company_address" label="Aadress" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="company_email" label="E-post" type="email" />
                <flux:input wire:model="company_phone" label="Telefon" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="quote_validity_days" label="Pakkumise vaikimisi kehtivus">
                    <flux:select.option value="3">3 päeva</flux:select.option>
                    <flux:select.option value="7">7 päeva</flux:select.option>
                    <flux:select.option value="14">14 päeva</flux:select.option>
                </flux:select>
            </div>
        </div>

        <div class="flex justify-end">
            <flux:button type="submit" variant="primary">Salvesta</flux:button>
        </div>
    </form>
</section>
