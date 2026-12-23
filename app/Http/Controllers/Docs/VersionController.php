<?php

namespace App\Http\Controllers\Docs;

use App\Actions\Docs\ManageVersions;
use App\Http\Controllers\Controller;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Managers keep earlier versions of the guides for the public version picker. */
class VersionController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current, ManageVersions $versions): RedirectResponse
    {
        $this->authorize('docs.library', $current->workspace);
        $this->inBag('newVersion', function () use ($request, $current, $versions) {
            $data = $request->validate(['label' => ['required', 'string', 'max:40', 'regex:/[A-Za-z0-9]/']]);
            $versions->keepCurrentAs($request->user(), $current->workspace, $data['label']);
        });

        return $this->back($current, 'Version kept. Its readers keep today\'s guides while you edit the latest ones.');
    }

    public function update(Request $request, CurrentWorkspace $current, ManageVersions $versions, string $version): RedirectResponse
    {
        $record = $current->workspace->helpVersions()->whereKey($version)->firstOrFail();
        $this->authorize('docs.library', $current->workspace);
        $this->inBag('version'.$record->id, function () use ($request, $current, $versions, $record) {
            $data = $request->validate(['label' => ['required', 'string', 'max:40', 'regex:/[A-Za-z0-9]/']]);
            $versions->rename($request->user(), $current->workspace, $record, $data['label']);
        });

        return $this->back($current, 'Version renamed.');
    }

    public function destroy(Request $request, CurrentWorkspace $current, ManageVersions $versions, string $version): RedirectResponse
    {
        $record = $current->workspace->helpVersions()->whereKey($version)->firstOrFail();
        $this->authorize('docs.library', $current->workspace);
        $this->inBag('version'.$record->id, function () use ($request, $current, $versions, $record) {
            $request->validate(['confirm_label' => ['required', 'string']]);
            if ($request->input('confirm_label') !== $record->label) {
                throw ValidationException::withMessages(['confirm_label' => 'Type the version name exactly to delete it.']);
            }
            $versions->delete($request->user(), $current->workspace, $record);
        });

        return $this->back($current, 'Version deleted.');
    }

    private function inBag(string $bag, callable $work): void
    {
        try {
            $work();
        } catch (ValidationException $e) {
            throw $e->errorBag($bag);
        }
    }

    private function back(CurrentWorkspace $current, string $status): RedirectResponse
    {
        return redirect()->to(route('docs.library', $current->workspace->slug).'#versions')->with('status', $status)->setStatusCode(303);
    }
}
