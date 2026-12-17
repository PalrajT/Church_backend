<?php

namespace App\Http\Controllers\Public;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\System\Church;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegistrationLinkController extends Controller
{
    /**
     * POST /api/v1/public/registration-link/resolve
     *
     * Resolve an opaque ?c= registration link token to its church name.
     */
    public function resolve(Request $request)
    {
        try {
            $request->validate([
                'c' => 'required|string|max:40',
            ]);

            $name = Church::findByLinkToken($request->c)?->name;

            if (! $name) {
                return ApiResponse::send(404, null, 'Invalid or expired registration link.');
            }

            return ApiResponse::send(200, ['parish' => $name], 'Registration link resolved successfully.');
        } catch (ValidationException $e) {
            return ApiResponse::send(422, $e->errors(), 'Validation failed.', true);
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    /**
     * POST /api/v1/admin/registration-link/links
     *
     * Issue a stable random ?c= token per active church.
     */
    public function links()
    {
        try {
            $churches = Church::activeFromConfig()->sortBy('id')->values();

            $data = $churches->map(function (Church $church) {
                return [
                    'id' => $church->id,
                    'name' => $church->name,
                    'c' => $church->link_token,
                ];
            })->values();

            return ApiResponse::send(200, $data, 'Registration links retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }
}
