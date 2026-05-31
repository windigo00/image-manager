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
        $totalPages = (int)ceil($totalCount / $perPage);

        header('Content-Type: application/json');
        echo json_encode([
            'images' => $images,
            'totalCount' => $totalCount,
            'models' => $models,
            'tags' => $tags,
            'filters' => $filters,
            'sort' => $sort,
            'page' => $page,
            'totalPages' => $totalPages,
            'pagination_html' => $this->generatePaginationHtml($page, $totalPages, $filters, $sort)
        ]);
    }

    private function generatePaginationHtml(int $page, int $totalPages, array $filters, string $sort): string
    {
        if ($totalPages <= 1) return '';

        $html = '<div class="pagination">';
        $queryParams = $this->buildQueryString($filters, $sort, $page);

        if ($page > 1) {
            $prevPage = $page - 1;
            $prevUrl = $this->buildUrlWithPage($queryParams, $prevPage);
            $html .= '<a href="' . $prevUrl . '">‹ Prev</a>';
        }

        for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++) {
            $url = $this->buildUrlWithPage($queryParams, $p);
            $activeClass = ($p === $page) ? ' class="current"' : '';
            $html .= '<a href="' . $url . '"' . $activeClass . '>' . $p . '</a>';
        }

        if ($page < $totalPages) {
            $nextPage = $page + 1;
            $nextUrl = $this->buildUrlWithPage($queryParams, $nextPage);
            $html .= '<a href="' . $nextUrl . '">Next ›</a>';
        }

        $html .= '</div>';
        return $html;
    }

    private function buildQueryString(array $filters, string $sort, int $page): string
    {
        // We don't include page here, because buildUrlWithPage adds it.
        // Actually, let's just return the base query parameters.
        $params = [];
        foreach ($filters as $k => $v) {
            if ($v !== '') $params[$k] = $v;
        }
        if ($sort !== '') $params['sort'] = $sort;

        return http_build_query($params);
    }

    private function buildUrlWithPage(string $queryString, int $page): string
    {
        $url = 'gallery.php?';
        if (!empty($queryString)) {
            $url .= $queryString;
            if (strpos($url, '&') === false && strpos($url, '?') !== false) {
                 // This is a bit messy because http_build_query doesn't handle the '?' prefix well if we append.
            }
        }
        
        // Let's simplify: just use a clean approach.
        $parts = explode('&', $queryString);
        $params = [];
        foreach ($parts as $part) {
            if ($part !== '') {
                $kv = explode('=', $part, 2);
                $params[$kv[0]] = $kv[1] ?? '';
            }
        }
        $params['page'] = $page;
        return 'gallery.php?' . http_build_query($params);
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
        $paginationHtml = $this->generatePaginationHtml($page, $totalPages, $filters, $sort);

        $viewFile = __DIR__ . '/templates/gallery_template.php';
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            echo "View template not found.";
        }
    }
}
