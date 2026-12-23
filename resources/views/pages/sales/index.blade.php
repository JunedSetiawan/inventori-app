<x-app-layout>
    <x-slot name="headerNav">
        {{ __('Sales') }}
    </x-slot>

    @can('manage-sales')
        <a href="{{ route('sales.create') }}" class="btn btn-secondary mb-4">Create</a>
    @endcan
    <x-splade-table :for="$sales">
        @can('manage-sales')
            <x-splade-cell Actions as="$sale">
                <div class="space-x-3">
                    @can('update', $sale)
                        <a href="{{ route('sales.edit', $sale->id) }}" class="btn btn-secondary">Edit</a>
                    @endcan
                    @can('delete', $sale)
                        <Link confirm href="{{ route('sales.destroy', $sale->id) }}" class="btn btn-error" method="DELETE">Delete
                        </Link>
                    @endcan
                </div>
            </x-splade-cell>
        @endcan
    </x-splade-table>
</x-app-layout>
