<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->modalDescription('A product that is part of an order is archived instead of deleted.')
                ->using(fn (Product $record): bool => $record->removeFromSale()),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ProductResource::storeImage($data);
    }
}
