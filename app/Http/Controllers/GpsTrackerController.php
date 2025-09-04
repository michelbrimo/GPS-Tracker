<?php

namespace App\Http\Controllers;

use App\Events\LocationUpdated;
use App\Models\Device;
use App\Models\GpsLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * @OA\Info(
 *   title="GPS Tracker Controller",
 *   version="1.0.0",
 *   description="This is the API documentation for the Tracker Controller."
 * )
 */
class GpsTrackerController extends Controller
{
    public function getLocations($deviceId, Request $request): JsonResponse
    {
        $request->validate([
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date|after_or_equal:start_date'
        ]);

        $query = GpsLocation::where('device_id', $deviceId)
                            ->orderBy('timestamp', 'desc');

        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('timestamp', [
                $request->start_date,
                $request->end_date
            ]);
        }

        $perPage = min($request->get('per_page', 100), 200); // Limit max per page to 200
        $locations = $query->paginate($perPage);

        return response()->json($locations);
    }

    /**
     * Get all devices with their latest location
     */
    public function getDevices(): JsonResponse
    {
        $devices = Device::with('latestLocation')->get();
        
        return response()->json($devices);
    }


/**
 * @OA\Post(
 *     path="/api/gps/receive",
 *     summary="Store GPS location data",
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             @OA\Property(property="imei", type="string", example="123456789012345", description="15-digits IMEI number"),
 *             @OA\Property(property="latitude", type="number", format="float", example=40.7128),
 *             @OA\Property(property="longitude", type="number", format="float", example=-74.0060),
 *             @OA\Property(property="phone_number", type="string", example="+1234567890"),
 *             @OA\Property(property="timestamp", type="string", format="date-time", example="2024-01-15T10:30:00Z", description="in ISO fromat")
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Location data successfully stored",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Location saved"),
 *             @OA\Property(property="device_id", type="integer", example=123),
 *             @OA\Property(property="location_id", type="integer", example=456)
 *         )
 *     ),

 * )
 */
    public function receiveData(Request $request): JsonResponse
    {
        try {
            // Validate incoming data
            $validated = $request->validate([
                'imei' => 'required|string|size:15', 
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
                'speed' => 'nullable|numeric|min:0',
                'altitude' => 'nullable|numeric',
                'heading' => 'nullable|numeric|between:0,360',
                'phone_number' => 'required|string|regex:/^[0-9+\-\s()]{10,20}$/',
                'timestamp' => 'required|date'
            ]);

            // Find or create device
            $device = Device::firstOrCreate(
                ['imei' => $validated['imei']],
                [
                    'name' => 'Device ' . $validated['imei'], 
                    'is_active' => true,
                    'phone_number' => $validated['imei'],
                ]
            );

            // Check if device is active
            if (!$device->is_active) {
                return response()->json([
                    'success' => false, 
                    'error' => 'Device is not active'
                ], 403);
            }

            // Save location data
            $location = GpsLocation::create([
                'device_id' => $device->id,
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'speed' => $validated['speed'] ?? null,
                'altitude' => $validated['altitude'] ?? null,
                'heading' => $validated['heading'] ?? null,
                'timestamp' => $validated['timestamp']
            ]);

            // Update device's last seen timestamp
            $device->update(['last_seen_at' => now()]);

            // Broadcast event for real-time updates
            event(new LocationUpdated($location));

            return response()->json([
                'success' => true, 
                'message' => 'Location saved',
                'device_id' => $device->id,
                'location_id' => $location->id
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false, 
                'error' => 'Validation failed',
                'details' => $e->errors()
            ], 422);
            
        } catch (\Exception $e) {
            Log::error('GPS data error: ' . $e->getMessage(), [
                'request_data' => $request->all(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false, 
                'error' => 'Internal server error'
            ], 500);
        }
    }
}