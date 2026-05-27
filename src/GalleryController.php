<?php
declare(strict_types=1);

namespace App;

class GalleryController
{
    private ImageRepository $repository;
    private ImageService $imageService;

    public function __construct(ImageRepository $repository, ImageService $imageService)
    {
        $this->repository = $repository;
        $this->imageService = $imageService;
    }

    public function handleRequest(): void
    {
        if ($this->isImageRequest()) {
            $this->handleImageRequest();
            return;
        }

        $this->handleGalleryView();
    }

    private function isImageRequest(): bool
    {
        // If id or path is present, it's an image request (thumbnail or full)
        return isset($_GET['id']) || isset($_GET['path']);
    }

    private function handleImageRequest(): void
    {
        $filePath = '';
        if (isset($_GET['id'])) {
            $image = $this->repository->findById((int)$_GET['id']);
            if ($image) {
                $filePath = $image['file_path'];
            }
        } elseif (isset($_GET['path'])) {
            $filePath = $_GET['path'];
        }

        $full = isset($_GET['full']) && $_GET['full'] == '1';

        if (!$filePath || !is_file($filePath)) {
            http_response_code(404);
            echo "Image not found";
            return;
        }

        if ($full) {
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
        $filters = [];
        if (!empty($_GET['q'])) $filters['q'] = $_GET['q'];
        if (!empty($_GET['tag'])) $filters['tag'] = $_GET['tag'];
        if (!empty($_GET['model'])) $filters['model'] = $_GET['model'];
        if (!empty($_GET['min_width'])) $filters['min_width'] = (int)$_GET['min_width'];
        if (!empty($_GET['min_height'])) $filters['min_height'] = (int)$_GET['min_height'];
        if (!empty($_GET['nsfw'])) $filters['nsfw'] = $_GET['nsfw'];

        $sort = $_GET['sort'] ?? 'newest';
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $perPage = 48;
        $offset = ($page - 1) * $perPage;

        $images = $this->repository->findMany($filters, $sort, $perPage, $offset);
        $totalCount = $this->repository->count($filters);
        $totalPages = (int)ceil($totalCount / $perPage);
        
        $models = $this->repository->getModels();
        $tags = $this->repository->getTopTags(40);

        // For simplicity, we'll just include the view logic here or in a separate file.
        // To keep it simple for this task, I will pass all data to a template.
        // In a real app, you'd use a Template Engine.
        $this->renderView([
            'images' => $images,
            'filters' => $filters,
            'sort' => $sort,
            'page' => $page,
            'totalPages' => $totalPages,
            'models' => $models,
            'tags' => $tags,
            'offset' => $offset,
            'perPage' => $perPage,
            'totalCount' => $totalCount,
            'imageService' => $this->imageService,
        ]);
    }

    private function renderView(array $data): void
    {
        // For now, we will just include the original gallery.php content 
        // but with variables replaced by $data.
        // This is a bit hacky for this refactor, but works for now.
        $viewFile = __DIR__ . '/../gallery_template.php'; // I'll create this.
        if (file_exists($viewFile)) {
            extract($data);
            include $viewFile;
        } else {
            echo "View template not found.";
        }
    }
}
