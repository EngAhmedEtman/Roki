<?php

namespace App\Services;

use App\Models\Design;
use App\Repositories\DesignRepository;
use Illuminate\Http\UploadedFile;

class DesignService
{
    protected $designRepository;
    protected $mediaService;

    public function __construct(DesignRepository $designRepository, MediaService $mediaService)
    {
        $this->designRepository = $designRepository;
        $this->mediaService = $mediaService;
    }

    public function createDesign(array $data, ?UploadedFile $image): Design
    {
        $design = $this->designRepository->create($data);

        if ($image) {
            $this->mediaService->attachImage($design, $image, 'designs');
        }

        return $design;
    }

    public function updateDesign(Design $design, array $data, ?UploadedFile $image): bool
    {
        $updated = $this->designRepository->update($design, $data);

        if ($image) {
            $this->mediaService->attachImage($design, $image, 'designs');
        }

        return $updated;
    }

    public function deleteDesign(Design $design): bool
    {
        // Delete associated media files before soft deleting the design
        $this->mediaService->deleteMedia($design, 'designs');
        return $this->designRepository->delete($design);
    }
}
