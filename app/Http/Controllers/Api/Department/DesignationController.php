<?php

namespace App\Http\Controllers\Api\Department;

use App\Http\Controllers\Controller;
use App\Services\Department\DesignationService;
use Illuminate\Http\Request;

class DesignationController extends Controller
{
    public function __construct(private readonly DesignationService $designationService)
    {
    }

    public function index(Request $request)
    {
        return response()->json([
            'message' => 'Designation list retrieved successfully',
            'data' => $this->designationService->index($request),
        ]);
    }

    public function store(Request $request)
    {
        return response()->json([
            'message' => 'Designation created successfully',
            'data' => $this->designationService->store($request),
        ], 201);
    }

    public function show(int $id)
    {
        return response()->json(['data' => $this->designationService->show($id)]);
    }

    public function update(Request $request, int $id)
    {
        return response()->json([
            'message' => 'Designation updated successfully',
            'data' => $this->designationService->update($request, $id),
        ]);
    }

    public function destroy(int $id)
    {
        $this->designationService->destroy($id);

        return response()->json(['message' => 'Designation deleted successfully']);
    }
}
