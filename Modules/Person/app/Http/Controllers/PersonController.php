<?php

namespace Modules\Person\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Person\Actions\Backend\ArchivePersonAction;
use Modules\Person\Actions\DetectDuplicatePersonAction;
use Modules\Person\Models\Person;

class PersonController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Person::class, 'person');
    }

    public function index(Request $request)
    {
        $persons = Person::query()
            ->with('user:id,name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->string('search') . '%';
                $q->where(fn ($sub) => $sub->where('legal_name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderBy('legal_name')
            ->paginate(20)
            ->withQueryString();

        return view('person::index', compact('persons'));
    }

    public function create()
    {
        return view('person::create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'legal_name' => ['required', 'string', 'max:255'],
            'email'      => ['nullable', 'email', 'max:255'],
            'phone'      => ['nullable', 'string', 'max:20'],
        ]);

        $person = Person::create($validated + ['source' => 'manual', 'created_by' => auth()->id()]);

        return redirect()->route('backend.persons.show', $person)->with('success', 'Đã tạo hồ sơ cá nhân.');
    }

    public function show(Person $person, DetectDuplicatePersonAction $detectDuplicates)
    {
        $person->loadMissing(['user:id,name,lifecycle_status', 'assignments.position.department']);
        $duplicates = $detectDuplicates->handle($person);

        return view('person::show', compact('person', 'duplicates'));
    }

    public function edit(Person $person)
    {
        return view('person::edit', compact('person'));
    }

    public function update(Request $request, Person $person): RedirectResponse
    {
        $validated = $request->validate([
            'legal_name' => ['required', 'string', 'max:255'],
            'email'      => ['nullable', 'email', 'max:255'],
            'phone'      => ['nullable', 'string', 'max:20'],
        ]);

        $person->update($validated);

        return redirect()->route('backend.persons.show', $person)->with('success', 'Đã cập nhật hồ sơ.');
    }

    public function destroy(Person $person, ArchivePersonAction $action): RedirectResponse
    {
        $this->authorize('update', $person);
        $action->handle($person);

        return redirect()->route('backend.persons.index')->with('success', 'Đã lưu trữ hồ sơ.');
    }
}
