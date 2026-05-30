<?php
declare(strict_types=1);

namespace AI\ImageManager;

use AI\ImageManager\Core\HttpRequest;
use AI\ImageManager\Services\ImageRepository;
use AI\ImageManager\Services\ImageService;

final class GalleryController
{
    public function __construct(
        private ImageRepository $repository,
        private ImageService $imageService,
        private HttpRequest $request,
    ) {

    }

    public function handleRequest(): void
    {
        if ($this->request->isImageRequest()) {
            $this->handleImageRequest();
            return;
        }

        $this->handleGalleryView();
    }

    private function handleImageRequest(): void
    {
        $filePath = '';
        $image = $this->repository->findById($this->request->getImageId());
        if ($image !== null) {
            $filePath = $image['file_path'];
        }

        if (!$filePath || !is_file($filePath)) {
            http_response_code(404);
            echo "Image not found";
            return;
        }

        if ($this->request->getFullImage()) {
            $this->imageService->serveImage($filePath);
        } else {
            $thumbPath = $this->imageService->getThumbnailPath($filePath);
            if ($thumbPath && is_file($thumbPath)) {
                $this->imageService->serveImage($thumbPath);
            } else {
                http_response_code(404);
                echo "Thumbnail not found";
            }
        }
    }

    public function handleGalleryView(): void
    {
        // Collect filters from GET
        $filters = $this->request->getFilters();
        $sort = $this->request->getSorting();
        $page = $this->request->getPage();
        $perPage = 48;
        $offset = ($page - 1) * $perPage;

        $imageIterator = $this->repository->findMany(
            $filters,
            $sort,
            $perPage,
            $offset,
        );
        $totalCount = $this->repository->count($filters);
        $totalPages = (int)ceil($totalCount / $perPage);

        $models = $this->repository->getModels();
        $tags = $this->repository->getTopTags(40);

        // For simplicity, we'll just include the view logic here or in a separate file.
        // To keep it simple for this task, I will pass all data to a template.
        // In a real app, you'd use a Template Engine.
        $this->renderView(
            $imageIterator,
            $models,
            $tags,
            $filters,
            $sort,
            $page,
            $totalPages,
            $offset,
            $perPage,
            $totalCount,
        );
    }

    /**
     * @param array<string> $models
     * @param array<int, string> $tags
     * @param array<string, string> $filters
     * @return void
     */
    private function renderView(
        \Iterator $imageIterator,
        array $models,
        array $tags,
        array $filters,
        string $sort,
        int $page,
        int $totalPages,
        int $offset,
        int $perPage,
        int $totalCount,
    ): void {
        $imageService = $this->imageService;
        // For now, we will just include the original gallery.php content
        // but with variables replaced by $data.
        // This is a bit hacky for this refactor, but works for now.
        $viewFile = __DIR__ . '/templates/gallery_template.php'; // I'll create this.
        if (file_exists($viewFile)) {

            include $viewFile;
        } else {
            echo "View template not found.";
        }
    }
}
