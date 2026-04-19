<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpsertStoreSettingRequest;
use App\Models\StoreSetting;
use Illuminate\Http\JsonResponse;

class StoreSettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => StoreSetting::singleton()->toApiArray(),
        ]);
    }

    public function update(UpsertStoreSettingRequest $request): JsonResponse
    {
        $settings = StoreSetting::singleton();

        $settings->fill($this->resolvePayload($request->validated()));
        $settings->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Parametres de la boutique mis a jour avec succes.',
            'data' => $settings->fresh()->toApiArray(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, string>
     */
    private function resolvePayload(array $validated): array
    {
        return [
            'shop_name' => $this->normalizeString($validated['shopName'] ?? null),
            'support_email' => $this->normalizeString($validated['supportEmail'] ?? null),
            'phone' => $this->normalizeString($validated['phone'] ?? null),
            'whatsapp' => $this->normalizeString($validated['whatsapp'] ?? null),
            'address' => $this->normalizeString($validated['address'] ?? null),
            'facebook' => $this->normalizeString($validated['facebook'] ?? null),
            'instagram' => $this->normalizeString($validated['instagram'] ?? null),
            'tiktok' => $this->normalizeString($validated['tiktok'] ?? null),
            'youtube' => $this->normalizeString($validated['youtube'] ?? null),
            'working_days' => $this->normalizeString($validated['workingDays'] ?? null),
            'opening_time' => $this->normalizeString($validated['openingTime'] ?? null),
            'closing_time' => $this->normalizeString($validated['closingTime'] ?? null),
        ];
    }

    private function normalizeString(?string $value): string
    {
        return trim((string) $value);
    }
}