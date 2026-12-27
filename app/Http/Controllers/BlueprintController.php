<?php

namespace App\Http\Controllers;

use App\Http\Requests\Blueprint\IndexBlueprintRequest;
use App\Http\Requests\Blueprint\UpdateBlueprintRequest;
use App\Http\Resources\BlueprintResource;
use App\Models\BlueprintProductAttrGroup;
use App\Services\BlueprintService;
use App\Utils\ApiResponse;
use Illuminate\Http\JsonResponse;

class BlueprintController extends Controller
{
    public function __construct(
        private ApiResponse $response,
        private BlueprintService $blueprintService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(IndexBlueprintRequest $request): JsonResponse
    {
        $validate = $request->validated();
        $search = $validate['search'] ?? '';
        $per_page = $validate['per_page'] ?? 30;
        $sort_by = $validate['sort_by'] ?? null;
        $sort_order = $validate['sort_order'] ?? null;
        $blueprints = $this->blueprintService->getBlueprints($search, $per_page, $sort_by, $sort_order);
        return $this->response->success(
            BlueprintResource::collection($blueprints),
            'Fetch Blueprints success',
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(BlueprintProductAttrGroup $blueprintProductAttrGroup): JsonResponse
    {
        $blueprint = $this->blueprintService->getBlueprint($blueprintProductAttrGroup);

        return $this->response->success(
            new BlueprintResource($blueprint),
            'Fetch Blueprint success',
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateBlueprintRequest $request, BlueprintProductAttrGroup $blueprintProductAttrGroup): JsonResponse
    {
        $data = $request->validated();
        $blueprint = $this->blueprintService->updateBlueprint($data, $blueprintProductAttrGroup);

        return $this->response->success(
            new BlueprintResource($blueprint),
            'Update Blueprint success',
        );
    }
}
