<?php

namespace App\Filament\Resources\CheckoutOrderResource\Pages;

use App\Filament\Resources\CheckoutOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EditCheckoutOrder extends EditRecord
{
    protected static string $resource = CheckoutOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    /**
     * A new payment status goes through updateStatus(), so the stock stays correct
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $status = $data['status'];
        $shipping = $data['shipping_status'];
        unset($data['status'], $data['shipping_status']);

        DB::transaction(function () use ($record, $data, $status, $shipping) {
            $shippingChanged = $shipping !== $record->shipping_status;
            $record->update($data);

            if ($status !== $record->status) {
                $record->updateStatus($status, 'Changed by admin ' . Auth::user()->name);
            }
            if ($shippingChanged) {
                $record->updateShippingStatus($shipping, 'Changed by admin ' . Auth::user()->name);
            }
        });

        return $record;
    }
}
