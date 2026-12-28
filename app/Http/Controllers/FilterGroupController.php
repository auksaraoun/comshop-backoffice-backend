<?php

namespace App\Http\Controllers;

use App\Http\Requests\FilterGroup\IndexFilterGroupRequest;
use App\Http\Requests\FilterGroup\UpdateFilterGroupRequest;
use App\Http\Resources\FilterGroupResource;
use App\Models\FilterGroup;
use App\Services\FilterGroupService;
use App\Utils\ApiResponse;
use Illuminate\Http\JsonResponse;

class FilterGroupController extends Controller
{
    public function __construct(
        private ApiResponse $response,
        private FilterGroupService $filterGroupService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(IndexFilterGroupRequest $request): JsonResponse
    {
        $validate = $request->validated();
        $search = $validate['search'] ?? '';
        $per_page = $validate['per_page'] ?? 30;
        $sort_by = $validate['sort_by'] ?? null;
        $sort_order = $validate['sort_order'] ?? null;
        $filterGroups = $this->filterGroupService->getFilterGroups($search, $per_page, $sort_by, $sort_order);
        return $this->response->success(
            FilterGroupResource::collection($filterGroups),
            'Fetch Filter Groups success',
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(FilterGroup $filterGroup): JsonResponse
    {
        $filterGroup = $this->filterGroupService->getFilterGroup($filterGroup);

        return $this->response->success(
            new FilterGroupResource($filterGroup),
            'Fetch Filter Group success',
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateFilterGroupRequest $request, FilterGroup $filterGroup): JsonResponse
    {
        $data = $request->validated();
        $filterGroup = $this->filterGroupService->updateFilterGroup($data, $filterGroup);

        return $this->response->success(
            new FilterGroupResource($filterGroup),
            'Update Filter Group success',
        );
    }
}
