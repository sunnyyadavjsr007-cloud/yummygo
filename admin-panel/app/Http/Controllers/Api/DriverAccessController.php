<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DriverAccess;
use App\Services\DriverAccessException;
use App\Services\DriverAccessForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The driver's own view of what they may work in, and asking for more. */
class DriverAccessController extends Controller
{
    public function __construct(private DriverAccess $access)
    {
    }

    public function show(Request $request): JsonResponse
    {
        return $this->ok($this->access->summary($request->user()));
    }

    /** The questions for one service, so the app draws the form itself. */
    public function form(Request $request, DriverAccessForm $form): JsonResponse
    {
        $d = $request->validate(['product' => ['required', 'in:' . implode(',', array_keys(DriverAccess::PRODUCTS))]]);

        return $this->ok(['product' => $d['product'], 'title' => 'Request ' . DriverAccess::PRODUCTS[$d['product']], 'fields' => $form->definition($d['product'])]);
    }

    /**
     * The filled-in form. The app sends a multipart request: `product`, `answers` (JSON) and one file per photo question
     * under `files[<key>]`. A plain JSON body with `answers` as an object works too.
     */
    public function request(Request $request, DriverAccessForm $form): JsonResponse
    {
        $d = $request->validate(['product' => ['required', 'in:' . implode(',', array_keys(DriverAccess::PRODUCTS))]]);
        $answers = $request->input('answers');
        if (is_string($answers)) {
            $answers = json_decode($answers, true);
        }
        $answers = is_array($answers) ? $answers : [];
        // older builds send message / vehicle fields at the top level
        foreach (['message', 'vehicle_type', 'vehicle_number'] as $k) {
            if (! isset($answers[$k]) && $request->filled($k)) {
                $answers[$k] = $request->input($k);
            }
        }
        $driver = $request->user();
        if ($this->access->enabled($driver, $d['product'])) {
            return response()->json(['success' => false, 'code' => 'ALREADY_ENABLED', 'message' => 'You can already work in ' . DriverAccess::PRODUCTS[$d['product']] . '.', 'data' => $this->access->summary($driver)], 409);
        }
        try {
            $clean = $request->has('answers') ? $form->validate($d['product'], $answers, (array) $request->file('files', [])) : $answers;
        } catch (\Illuminate\Validation\ValidationException $e) {
            $errors = $e->errors();

            return response()->json(['success' => false, 'code' => 'INVALID', 'message' => collect($errors)->flatten()->first() ?? 'Please check the form.', 'errors' => $errors], 422);
        }

        $documents = [];
        try {
            foreach ((array) $request->file('files', []) as $key => $file) {
                if ($file && $file->isValid()) {
                    $documents[$key] = \App\Services\MediaStorage::store($file, 'driver-access');
                }
            }
            $this->access->request($driver, $d['product'], ['answers' => $clean, 'documents' => $documents]);
        } catch (DriverAccessException $e) {
            foreach ($documents as $path) {
                \App\Services\MediaStorage::delete($path);
            }

            return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage(), 'data' => $this->access->summary($driver)], $e->status);
        }

        return $this->ok($this->access->summary($driver), 'Request sent. We will let you know once it is approved.');
    }

    private function ok(mixed $data, string $message = 'Request completed successfully'): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data]);
    }
}
