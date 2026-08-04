<?php

namespace Modules\Person\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Person\Actions\Backend\CommitPersonImportAction;
use Modules\Person\Actions\Backend\UploadAndValidatePersonImportAction;
use Modules\Person\Models\ImportBatch;
use Modules\Person\Models\Person;

class PersonImportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function create()
    {
        $this->authorize('create', Person::class);

        return view('person::imports.create');
    }

    public function store(Request $request, UploadAndValidatePersonImportAction $action): RedirectResponse
    {
        $this->authorize('create', Person::class);

        $request->validate(['import_file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:2048']]);

        $batch = $action->handle(TenantContext::getOrganizationId(), $request->file('import_file'), auth()->id());

        return redirect()->route('backend.person-imports.show', $batch)->with('success', 'Đã validate file — xem preview trước khi commit.');
    }

    public function show(ImportBatch $batch)
    {
        $this->authorize('create', Person::class);

        return view('person::imports.show', compact('batch'));
    }

    public function commit(ImportBatch $batch, CommitPersonImportAction $action): RedirectResponse
    {
        $this->authorize('create', Person::class);

        try {
            $action->handle($batch);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('backend.person-imports.show', $batch)->with('success', 'Đã commit import.');
    }
}
