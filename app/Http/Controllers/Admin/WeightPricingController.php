<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WeightPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WeightPricingController extends Controller
{
    public function index(): JsonResponse
    {
        $tiers = WeightPricing::orderBy('max_weight_kg')->get()
            ->map(fn (WeightPricing $t) => $this->transform($t))
            ->values();

        return response()->json(['status' => 'success', 'data' => $tiers]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'max_weight_kg' => 'required|numeric|min:0.1|unique:weight_pricings,max_weight_kg',
            'price' => 'required|numeric|min:0',
        ]);

        $tier = WeightPricing::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Palier de poids ajouté.',
            'data' => $this->transform($tier),
        ], 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $tier = WeightPricing::findOrFail($id);

        $validated = $request->validate([
            'max_weight_kg' => 'required|numeric|min:0.1|unique:weight_pricings,max_weight_kg,' . $tier->id,
            'price' => 'required|numeric|min:0',
        ]);

        $tier->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Palier mis à jour.',
            'data' => $this->transform($tier->fresh()),
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $tier = WeightPricing::findOrFail($id);
        $tier->delete();

        return response()->json(['status' => 'success', 'message' => 'Palier supprimé.']);
    }

    private function transform(WeightPricing $tier): array
    {
        return [
            'id' => $tier->id,
            'max_weight_kg' => $tier->max_weight_kg,
            'price' => $tier->price,
        ];
    }
}
