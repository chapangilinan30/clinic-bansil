<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Medicine;
use App\Models\PrescriptionItem;
use Illuminate\Database\QueryException;

class MedicineController extends Controller
{
    private const CATEGORIES = [
        'Cough',
        'Cold and Flu',
        'Fever',
        'Pain Relief',
        'Allergy',
        'Antibiotics',
        'Digestive Health',
        'Other',
    ];

    public function index()
    {
        $medicines = Medicine::orderBy('category')
            ->orderBy('name')
            ->get();

        $categories = collect(self::CATEGORIES)
            ->reject(fn ($category) => $category === 'Other')
            ->merge(
                Medicine::whereNotNull('category')
                    ->where('category', '!=', 'Other')
                    ->distinct()
                    ->orderBy('category')
                    ->pluck('category')
            )
            ->unique()
            ->sort()
            ->values();

        return view('doctor.medicines.index', compact('medicines', 'categories'));
    }

    // Store new medicine
    public function store(Request $request)
    {
        $existingCategories = Medicine::whereNotNull('category')
            ->where('category', '!=', 'Other')
            ->distinct()
            ->pluck('category');

        $allowedCategories = collect(self::CATEGORIES)
            ->merge($existingCategories)
            ->unique()
            ->all();

        $request->validate([
            'name' => 'required|string|max:255|unique:medicines,name',
            'category' => ['required', 'string', Rule::in($allowedCategories)],
            'custom_category' => 'required_if:category,Other|nullable|string|max:255',
        ]);

        Medicine::create([
            'name' => $request->name,
            'category' => $request->category === 'Other'
                ? trim($request->custom_category)
                : $request->category,
        ]);

        return back()->with('success', 'Medicine added successfully.');
    }

    // Delete medicine
    public function destroy($id)
    {
        $medicine = Medicine::findOrFail($id);

        if (PrescriptionItem::where('medicine_id', $medicine->id)->exists()) {
            return back()->with(
                'error',
                'This medicine cannot be removed because it is used in an existing prescription.'
            );
        }

        try {
            $medicine->delete();
        } catch (QueryException $exception) {
            if (PrescriptionItem::where('medicine_id', $medicine->id)->exists()) {
                return back()->with(
                    'error',
                    'This medicine cannot be removed because it is used in an existing prescription.'
                );
            }

            throw $exception;
        }

        return back()->with('success', 'Medicine removed successfully.');
    }
}