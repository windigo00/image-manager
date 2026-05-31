<?php
declare(strict_types=1);

namespace AI\ImageManager\Core;

class HttpRequest
{
    private array $request;
    private array $get;
    private array $post;
    private array $files;

    public function __construct()
    {
        $this->request = $_REQUEST;
        $this->get = $_GET;
        $this->post = $_POST;
        $this->files = $_FILES;
    }

    public function isJson(): bool
    {
        return isset($this->get['format']) && $this->get['format'] === 'json';
    }

    public function isFullImage(): bool
    {
        return isset($this->get['full']) && $this->get['full'] === '1';
    }

    public function getImageId(): ?int
    {
        return isset($this->get['id']) && is_numeric($this->get['id']) ? intval($this->get['id']) : null;
    }

    public function isImageRequest(): bool
    {
        // If id or path is present, it's an image request (thumbnail or full)
        return $this->getImageId() !== null;
    }


    /**
     * @return array<string, int|string>
     */
    public function getFilters(): array
    {
        $filters = [];
        if (isset($this->get['q'])){
            $filters['q'] = $this->get['q'];
        }
        if (isset($this->get['tag'])) {
            $filters['tag'] = $this->get['tag'];
        }
        if (isset($this->get['model'])) {
            $filters['model'] = $this->get['model'];
        }
        if (isset($this->get['min_width'])) {
            $filters['min_width'] = intval($this->get['min_width']);
        }
        if (isset($this->get['min_height'])) {
            $filters['min_height'] = intval($this->get['min_height']);
        }
        if (isset($this->get['nsfw'])){
            $filters['nsfw'] = $this->get['nsfw'];
        }
        return $filters;
    }

    public function getSorting(): string
    {
        return $this->get['sort'] ?? 'newest';
    }

    public function getPage(): int
    {
        return isset($this->get['page']) && is_numeric($this->get['page']) ? intval($this->get['page']) : 1;
    }
}
