<?php

namespace App\Domain\Routing\Services;

use App\Domain\Routing\Models\Redirect;

/**
 * Keeps 301s for moved URLs. Paths have no leading/trailing slash.
 * Call inside the owning transaction.
 */
final class RedirectManager
{
    public function moved(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        // The new path is live now; a redirect away from it would hide it.
        Redirect::query()->where('from_path', $to)->delete();

        // Collapse chains: anything that pointed at $from now points at $to.
        Redirect::query()->where('to_path', $from)->update(['to_path' => $to]);

        Redirect::query()->updateOrCreate(
            ['from_path' => $from],
            ['to_path' => $to, 'status_code' => 301],
        );
    }

    /** A live URL now exists at $path; drop any redirect from it. */
    public function pathIsLive(string $path): void
    {
        Redirect::query()->where('from_path', $path)->delete();
    }

    /** The target was deleted; its old URLs should 404, not redirect to a 404. */
    public function targetRemoved(string $path): void
    {
        Redirect::query()->where('to_path', $path)->delete();
    }

    public function find(string $path): ?Redirect
    {
        return Redirect::query()->where('from_path', $path)->first();
    }
}
