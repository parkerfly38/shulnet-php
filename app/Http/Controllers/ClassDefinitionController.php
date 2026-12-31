<?php

namespace App\Http\Controllers;

use App\Models\ClassDefinition;
use Illuminate\Http\Request;
use Dedoc\Scramble\Attributes\Group;

#[Group('School Management')]
class ClassDefinitionController extends Controller
{
    /**
     *  Get a paginated list of class definitions
     *
     * @authenticated
     */
    public function index(Request $request)
    {
        $perPage = (int) $request->input('per_page', 25);
        $q = $request->input('q');

        $query = ClassDefinition::with('teacher')->select('class_definitions.*');
        if ($q) {
            $query->where(function ($s) use ($q) {
                $s->where('name', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            });
        }

        $pag = $query->paginate($perPage);
        // add teacher_name to each item for UI convenience
        $pag->getCollection()->transform(function ($item) {
            $item->teacher_name = $item->teacher ? trim("{$item->teacher->first_name} {$item->teacher->last_name}") : null;

            return $item;
        });

        return response()->json($pag);
    }

    /**
     *  Get a single class definition
     *
     * @group Class Definitions
     *
     * @authenticated
     */
    public function show($id)
    {
        return response()->json(ClassDefinition::findOrFail($id));
    }

    /**
     *  Create a new class definition
     *
     * @group Class Definitions
     *
     * @authenticated
     */
    public function store(Request $request)
    {
        $model = ClassDefinition::create($this->validated($request));

        if ($request->header('X-Inertia')) {
            return redirect()->route('admin.school.class-definitions.index')->with('success', 'Class created successfully.');
        }

        return response()->json($model, 201);
    }

    /**
     *  Update an existing class definition
     *
     * @group Class Definitions
     *
     * @authenticated
     */
    public function update(Request $request, $id)
    {
        $model = ClassDefinition::findOrFail($id);
        $model->update($this->validated($request));

        if ($request->header('X-Inertia')) {
            return redirect()->route('admin.school.class-definitions.show', $model->id)->with('success', 'Class updated successfully.');
        }

        return response()->json($model);
    }

    /**
     *  Delete a class definition
     *
     * @group Class Definitions
     *
     * @authenticated
     */
    public function destroy($id)
    {
        $model = ClassDefinition::findOrFail($id);
        $model->delete();

        return response()->json(null, 204);
    }

    /** The fields the class forms send. */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'class_number' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'teacher_id' => 'nullable|integer|exists:teachers,id',
            'capacity' => 'nullable|integer|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'location' => 'nullable|string|max:255',
            'fee' => 'nullable|numeric|min:0',
        ]);
    }
}
