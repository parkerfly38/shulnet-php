<?php

namespace App\Http\Controllers;

use App\Models\Teacher;
use Illuminate\Http\Request;
use Dedoc\Scramble\Attributes\Group;

#[Group('School Management')]
class TeacherController extends Controller
{
    /**
     *  Get a paginated list of teachers
     *
     * @group Teachers
     *
     * @authenticated
     */
    public function index(Request $request)
    {
        $perPage = (int) $request->input('per_page', 25);
        $q = $request->input('q');

        $query = Teacher::query();
        if ($q) {
            $query->where(function ($s) use ($q) {
                $s->where('first_name', 'like', "%{$q}%")
                    ->orWhere('last_name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            });
        }

        return response()->json($query->paginate($perPage));
    }

    /**
     *  Get a single teacher
     *
     * @group Teachers
     *
     * @authenticated
     */
    public function show($id)
    {
        return response()->json(Teacher::findOrFail($id));
    }

    /**
     *  Create a new teacher
     *
     * @group Teachers
     *
     * @authenticated
     */
    public function store(Request $request)
    {
        $model = Teacher::create($this->validated($request));

        if ($request->header('X-Inertia')) {
            return redirect()->route('admin.school.teachers.index')->with('success', 'Teacher created successfully.');
        }

        return response()->json($model, 201);
    }

    /**
     *  Update an existing teacher
     *
     * @group Teachers
     *
     * @authenticated
     */
    public function update(Request $request, $id)
    {
        $model = Teacher::findOrFail($id);
        $model->update($this->validated($request));

        if ($request->header('X-Inertia')) {
            return redirect()->route('admin.school.teachers.show', $model->id)->with('success', 'Teacher updated successfully.');
        }

        return response()->json($model);
    }

    /**
     *  Delete a teacher
     *
     * @group Teachers
     *
     * @authenticated
     */
    public function destroy($id)
    {
        $model = Teacher::findOrFail($id);
        $model->delete();

        return response()->json(null, 204);
    }

    /** The fields the teacher forms send. */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => 'nullable|string|max:255',
            'first_name' => 'nullable|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'position_title' => 'nullable|string|max:255',
            'emploee_code' => 'nullable|string|max:255',
            'qualifications' => 'nullable|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'picture_url' => 'nullable|string|max:255',
        ]);
    }
}
