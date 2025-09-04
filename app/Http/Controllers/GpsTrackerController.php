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

    /**
 * @OA\Post(
 *     path="/api/gps/receive",
 *     description="Receive the Device Location and store it, and it creates the device if not found",
 *     tags={"GPS"},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             @OA\Property(property="imei", type="string", example="123456789012345", description="15-digit IMEI number of the tracking device"),
 *             @OA\Property(property="latitude", type="number", format="float", example=40.7128, description="Latitude coordinate (-90 to 90)"),
 *             @OA\Property(property="longitude", type="number", format="float", example=-74.0060, description="Longitude coordinate (-180 to 180)"),
 *             @OA\Property(property="speed", type="number", format="float", example=65.5, description="Speed in km/h"),
 *             @OA\Property(property="altitude", type="number", format="float", example=50, description="Altitude in meters above sea level"),
 *             @OA\Property(property="heading", type="number", format="float", example=180.5, description="Heading direction in degrees (0-360)"),
 *             @OA\Property(property="phone_number", type="string", example="+1234567890", description="Phone number associated with the device"),
 *             @OA\Property(property="timestamp", type="string", format="date-time", example="2024-01-15T10:30:00Z", description="UTC timestamp of the location reading")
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

/**
 * @OA\Get(
 *     path="/api/gps/locations/{deviceId}",
 *     description="Retrieves paginated GPS location history for a device with optional date filtering",
 *     tags={"GPS"},
 *     @OA\Parameter(
 *         name="deviceId",
 *         in="path",
 *         required=true,
 *         description="ID of the device to retrieve locations for",
 *         @OA\Schema(type="integer", example=123)
 *     ),
 *     @OA\Parameter(
 *         name="start_date",
 *         in="query",
 *         required=false,
 *         description="Start date for filtering locations (YYYY-MM-DD)",
 *         @OA\Schema(type="string", format="date", example="2024-01-01")
 *     ),
 *     @OA\Parameter(
 *         name="end_date",
 *         in="query",
 *         required=false,
 *         description="End date for filtering locations (YYYY-MM-DD)",
 *         @OA\Schema(type="string", format="date", example="2024-01-15")
 *     ),
 *     @OA\Parameter(
 *         name="per_page",
 *         in="query",
 *         required=false,
 *         description="Number of items per page (max: 200)",
 *         @OA\Schema(type="integer", minimum=1, maximum=200, default=100, example=50)
 *     ),
 *     @OA\Parameter(
 *         name="page",
 *         in="query",
 *         required=false,
 *         description="Page number",
 *         @OA\Schema(type="integer", default=1, example=3)
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Device Locations Fetched Successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="current_page", type="integer", example=1),
 *             @OA\Property(property="data", type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=1),
 *                     @OA\Property(property="device_id", type="integer", example=123),
 *                     @OA\Property(property="latitude", type="number", format="float", example=40.7128),
 *                     @OA\Property(property="longitude", type="number", format="float", example=-74.0060),
 *                     @OA\Property(property="speed", type="number", format="float", example=65.5),
 *                     @OA\Property(property="altitude", type="number", format="float", example=125.3),
 *                     @OA\Property(property="heading", type="number", format="float", example=180.5),
 *                     @OA\Property(property="timestamp", type="string", format="date-time", example="2024-01-15T10:30:00Z"),
 *                     @OA\Property(property="created_at", type="string", format="date-time", example="2024-01-15T10:30:00Z"),
 *                     @OA\Property(property="updated_at", type="string", format="date-time", example="2024-01-15T10:30:00Z")
 *                 )
 *             ),
 *             @OA\Property(property="first_page_url", type="string", example="http://example.com/gps/locations/123?page=1"),
 *             @OA\Property(property="from", type="integer", example=1),
 *             @OA\Property(property="last_page", type="integer", example=5),
 *             @OA\Property(property="last_page_url", type="string", example="http://example.com/gps/locations/123?page=5"),
 *             @OA\Property(property="links", type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="url", type="string", nullable=true),
 *                     @OA\Property(property="label", type="string"),
 *                     @OA\Property(property="active", type="boolean")
 *                 )
 *             ),
 *             @OA\Property(property="next_page_url", type="string", nullable=true),
 *             @OA\Property(property="path", type="string", example="http://example.com/gps/locations/123"),
 *             @OA\Property(property="per_page", type="integer", example=50),
 *             @OA\Property(property="prev_page_url", type="string", nullable=true),
 *             @OA\Property(property="to", type="integer", example=50),
 *             @OA\Property(property="total", type="integer", example=250)
 *         )
 *     ),
 * )
 */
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
        $locations = $query->paginate($perPage, '*', 'page', $request->get('page', 1));

        return response()->json($locations);
    }

/**
 * @OA\Get(
 *     path="/api/gps/devices",
 *     description="Retrieves a list of all tracking devices with their most recent GPS location data",
 *     tags={"GPS"},
 *     @OA\Response(
 *         response=200,
 *         description="Successful operation",
 *         @OA\JsonContent(
 *             type="array",
 *             @OA\Items(
 *                 type="object",
 *                 @OA\Property(property="id", type="integer", example=1, description="Device ID"),
 *                 @OA\Property(property="imei", type="string", example="123456789012345", description="15-digit IMEI number"),
 *                 @OA\Property(property="name", type="string", example="Device 123456789012345", description="Device name"),
 *                 @OA\Property(property="phone_number", type="string", example="123456789012345", description="Phone number associated with device"),
 *                 @OA\Property(property="is_active", type="string", example="1", description="Device activation status (1 = active, 0 = inactive)"),
 *                 @OA\Property(property="created_at", type="string", format="date-time", example="2025-09-04T09:18:18.000000Z", description="Device creation timestamp"),
 *                 @OA\Property(property="updated_at", type="string", format="date-time", example="2025-09-04T09:18:18.000000Z", description="Device last update timestamp"),
 *                 @OA\Property(
 *                     property="latest_location",
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=2, description="Location ID"),
 *                     @OA\Property(property="device_id", type="integer", example=1, description="Associated device ID"),
 *                     @OA\Property(property="latitude", type="string", example="33.34540000", description="Latitude coordinate"),
 *                     @OA\Property(property="longitude", type="string", example="42.56430000", description="Longitude coordinate"),
 *                     @OA\Property(property="speed", type="string", example="0.00", description="Speed in km/h"),
 *                     @OA\Property(property="altitude", type="string", example="10.00", description="Altitude in meters"),
 *                     @OA\Property(property="heading", type="integer", example=90, description="Heading direction in degrees"),
 *                     @OA\Property(property="timestamp", type="string", format="date-time", example="2025-09-04T09:24:39.000000Z", description="Location timestamp"),
 *                     @OA\Property(property="created_at", type="string", format="date-time", example="2025-09-04T09:24:41.000000Z", description="Location creation timestamp"),
 *                     @OA\Property(property="updated_at", type="string", format="date-time", example="2025-09-04T09:24:41.000000Z", description="Location last update timestamp")
 *                 )
 *             )
 *         )
 *     ),
 * )
 */
    public function getDevices(): JsonResponse
    {
        $devices = Device::with('latestLocation')->get();
        
        return response()->json($devices);
    }


}