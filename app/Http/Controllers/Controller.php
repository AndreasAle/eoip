<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;

    /** Jalankan aksi domain; ubah DomainException menjadi pesan error yang bisa dibaca pengguna. */
    protected function attempt(callable $fn, string $success)
    {
        try {
            $result = $fn();

            return $result instanceof \Symfony\Component\HttpFoundation\Response ? $result : back()->with('success', $success);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
