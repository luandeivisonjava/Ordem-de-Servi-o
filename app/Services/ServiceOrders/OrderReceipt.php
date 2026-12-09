<?php

namespace App\Services\ServiceOrders;

use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Rules\SafeServiceOrderPhoto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\File;

class OrderReceipt
{
    public function __construct(private OrderWorkflow $workflow) {}

    public function receive(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        // Validate even when called outside the HTTP controller.
        Validator::make($data, [
            'photos' => ['required', 'array', 'min:5', 'max:20'],
            'photos.*' => ['bail', 'required', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(10 * 1024), new SafeServiceOrderPhoto],
        ], ['photos.min' => 'O recebimento exige pelo menos cinco fotografias válidas.'])->validate();
        $stored = [];
        try {
            return $this->workflow->locked($order, $actor, 'receive', function ($order) use ($actor, $data, &$stored) {
                $this->workflow->state($order, [ServiceOrderStatus::Open]);
                $receipt = $order->receipt()->create([
                    ...collect($data)->only(['physical_condition', 'functional_condition', 'reported_accessories', 'appearance_notes', 'customer_observations'])->all(),
                    'received_by' => $actor->id, 'received_at' => now(),
                ]);
                foreach ($data['photos'] as $index => $file) {
                    $path = $file->store($order->id.'/'.$receipt->id, 'service_order_photos');
                    $stored[] = $path;
                    $receipt->photos()->create([
                        'service_order_id' => $order->id, 'uploaded_by' => $actor->id,
                        'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                        'file_path' => $path, 'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(),
                        'photo_type' => 'intake', 'description' => $data['photo_descriptions'][$index] ?? null,
                        'customer_visible' => $data['share_photos'] ?? false,
                    ]);
                }
                $order->received_at = $receipt->received_at;
                $this->workflow->move($order, $actor, ServiceOrderStatus::Received, 'received');
            });
        } catch (\Throwable $exception) {
            // Only files newly written by this failed operation are removed.
            Storage::disk('service_order_photos')->delete($stored);
            throw $exception;
        }
    }
}
