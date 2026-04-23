<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Wilaya;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WilayaController extends Controller
{
    public function index(): JsonResponse
    {
        $wilayas = Wilaya::orderBy('name')->get()->map(fn (Wilaya $w) => $this->transform($w))->values();

        return response()->json(['status' => 'success', 'data' => $wilayas]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:wilayas,name',
            'delivery_price' => 'required|numeric|min:0',
            'delivery_price_agency' => 'required|numeric|min:0',
            'is_active' => 'boolean',
        ]);

        $wilaya = Wilaya::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Wilaya ajoutée avec succès.',
            'data' => $this->transform($wilaya),
        ], 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $wilaya = Wilaya::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:wilayas,name,' . $wilaya->id,
            'delivery_price' => 'required|numeric|min:0',
            'delivery_price_agency' => 'required|numeric|min:0',
            'is_active' => 'boolean',
        ]);

        $wilaya->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Wilaya mise à jour.',
            'data' => $this->transform($wilaya->fresh()),
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $wilaya = Wilaya::findOrFail($id);
        $wilaya->delete();

        return response()->json(['status' => 'success', 'message' => 'Wilaya supprimée.']);
    }

    private function transform(Wilaya $w): array
    {
        return [
            'id' => $w->id,
            'name' => $w->name,
            'delivery_price' => $w->delivery_price,
            'delivery_price_agency' => $w->delivery_price_agency,
            'is_active' => $w->is_active,
        ];
    }
}
