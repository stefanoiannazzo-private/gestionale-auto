<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\StockEntry;
use App\Models\StockPhoto;
use App\Services\Vehicles\PhotoService;
use App\Services\Vehicles\VehicleException;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Galleria del ciclo di stock (permesso vehicles.manage). */
class VehiclePhotoController extends Controller
{
    public function __construct(private readonly PhotoService $photos, private readonly TenantStorage $storage) {}

    /**
     * Un file per richiesta: l'interfaccia invia le foto in sequenza mostrando l'avanzamento,
     * così un caricamento numeroso non supera i limiti di tempo del server.
     */
    public function store(Request $request, StockEntry $stockEntry): JsonResponse|RedirectResponse
    {
        $request->validate([
            'photo' => [
                'required', 'file',
                'mimetypes:'.implode(',', config('vehicles.photos.mimes')),
                'max:'.config('vehicles.photos.max_kb'),
            ],
        ], [
            'photo.mimetypes' => 'Formato non ammesso: carica foto JPEG, PNG o WebP.',
            'photo.max' => 'La foto supera la dimensione massima consentita.',
        ]);

        try {
            $photo = $this->photos->upload($stockEntry, $request->file('photo'), $request->user());
        } catch (VehicleException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['id' => $photo->id], 201)
            : back()->with('status', 'Foto caricata.');
    }

    public function cover(StockEntry $stockEntry, StockPhoto $photo): RedirectResponse
    {
        $this->photos->setCover($stockEntry, $photo);

        return back()->with('status', 'Copertina aggiornata.');
    }

    public function reorder(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        $data = $request->validate(['order' => ['required', 'array', 'max:500'], 'order.*' => ['integer']]);

        try {
            $this->photos->reorder($stockEntry, $data['order']);
        } catch (VehicleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Ordine delle foto salvato.');
    }

    public function destroy(StockEntry $stockEntry, StockPhoto $photo): RedirectResponse
    {
        $this->photos->delete($stockEntry, $photo);

        return back()->with('status', 'Foto eliminata.');
    }

    /** Variante servita dal disco privato dopo l'autorizzazione; mai un percorso pubblico. */
    public function show(StockEntry $stockEntry, StockPhoto $photo, string $variant): StreamedResponse
    {
        $path = $this->photos->variantPath($photo, $variant);
        abort_if($path === null, 404);

        return $this->storage->disk()->response($path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
