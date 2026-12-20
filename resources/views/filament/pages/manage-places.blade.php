<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">
            ولسوالی زیاته کړی
        </x-slot>

        <form wire:submit="saveDistrict">
            {{ $this->districtForm }}

            <x-filament::button type="submit">
                ثبت
            </x-filament::button>
        </form>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">
            کلی زیات کړی
        </x-slot>

        <form wire:submit="saveVillage">
            {{ $this->villageForm }}

            <x-filament::button type="submit">
                ثبت
            </x-filament::button>
        </form>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">
            ثبت شوي اضافي ځایونه
        </x-slot>

        {{ $this->table }}
    </x-filament::section>
</x-filament-panels::page>
