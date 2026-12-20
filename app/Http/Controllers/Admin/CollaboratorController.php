<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CollaboratorRequest;
use App\Models\Collaborator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CollaboratorController extends Controller
{
    public function index(): Response
    {
        $search = request('search');

        $collaborators = Collaborator::query()
            ->when($search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('website', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/collaborators/Index', [
            'collaborators' => $collaborators,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/collaborators/Create');
    }

    public function store(CollaboratorRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['image'] = $this->storeImage($request->file('image'));

        Collaborator::create($data);

        return redirect()
            ->route('admin.collaborators.index')
            ->with('success', 'El colaborador se creó correctamente.');
    }

    public function edit(Collaborator $collaborator): Response
    {
        return Inertia::render('admin/collaborators/Edit', [
            'collaborator' => $collaborator,
        ]);
    }

    public function update(
        CollaboratorRequest $request,
        Collaborator $collaborator
    ): RedirectResponse {
        $data = $request->validated();
        unset($data['image']);

        $previousImage = null;

        if ($request->hasFile('image')) {
            $previousImage = $collaborator->image;
            $data['image'] = $this->storeImage($request->file('image'));
        }

        $collaborator->update($data);

        if ($previousImage) {
            Storage::disk('public')->delete($previousImage);
        }

        return redirect()
            ->route('admin.collaborators.index')
            ->with('success', 'El colaborador se actualizó correctamente.');
    }

    public function destroy(Collaborator $collaborator): RedirectResponse
    {
        $collaborator->delete();

        Storage::disk('public')->delete($collaborator->image);

        return redirect()
            ->route('admin.collaborators.index')
            ->with('success', 'El colaborador se eliminó correctamente.');
    }

    private function storeImage(UploadedFile $image): string
    {
        $filename = $image->hashName();

        $image->move(storage_path('app/public/collaborators'), $filename);

        return 'collaborators/'.$filename;
    }
}
