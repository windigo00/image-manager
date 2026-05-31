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

        if ($this->request->isJson()) {
            $this->handleJsonResponse();
            return;
        }

        $this->handleGalleryView();
    }

    private function handleJsonResponse(): void
    {
        $filters = $this->request->getFilters();
        $sort = $this->request->getSorting();
        $page = $this->request->getPage();
        $perPage = 100;
        $offset = ($page - 1) * $perPage;

        $imageIterator = $this->repository->findMany(
            $filters,
            $sort,
            $perPage,
            $offset,
        );

        $images = [];
        foreach ($imageIterator as $img) {
            $images[] = array_merge($img, [
                'thumbnail_url' => 'gallery.php?id=' . $img['id'],
                'full_url' => 'gallery.php?id=' . $img['id'] . '&full=1',
                'file_name' => basename($img['file_path'])
            ]);
        }

        $totalCount = $this->repository->count($filters);
        $models = $this->repository->getModels();
        $tags = $this->repository->getTopTags(40);

        header('Content-Type: application/json');
        echo json_encode([
            'images' => $images,
            'totalCount' => $totalCount,
            'models' => $models,
            'tags' => $tags,
            'filters' => $filters,
            'sort' => $sort,
            'page' => $page,
            'totalPages' => (int)ceil($totalCount / $perPage),
        ]);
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

        if ($this->request->isFullImage()) {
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

        $viewFile = __DIR__ . '/templates/gallery_template.php';
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            echo "View template not found.";
        }
    }
}
