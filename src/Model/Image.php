<?php
declare(strict_types=1);

namespace AI\ImageManager\Model;

class Image
{
    public function __construct(
        private ?int $id,
        private string $file_path,
        private string $file_name,
        private ?string $file_size,
        private ?int $width,
        private ?int $height,
        private string $prompt,
        private string $negative_prompt,
        private string $model,
        private int $seed,
        private int $steps,
        private int $cfg_scale,
        private string $sampler,
        private int $indexed_at,
        private bool $nsfw_flag = false,
        private ?string $nsfw_reason = null,
        private bool $nsfw_score = false,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(int $id): void
    {
        $this->id = $id;
    }

    public function getFilePath(): string
    {
        return $this->file_path;
    }

    public function setFilePath(string $file_path): void
    {
        $this->file_path = $file_path;
    }

    public function getFileName(): string
    {
        return $this->file_name;
    }

    public function setFileName(string $file_name): void
    {
        $this->file_name = $file_name;
    }

    public function getFileSize(): ?string
    {
        return $this->file_size;
    }

    public function setFileSize(?string $file_size): void
    {
        $this->file_size = $file_size;
    }

    public function getWidth(): ?int
    {
        return $this->width;
    }

    public function setWidth(?int $width): void
    {
        $this->width = $width;
    }

    public function getHeight(): ?int
    {
        return $this->height;
    }

    public function setHeight(?int $height): void
    {
        $this->height = $height;
    }

    public function getPrompt(): string
    {
        return $this->prompt;
    }

    public function setPrompt(string $prompt): void
    {
        $this->prompt = $prompt;
    }

    public function getNegativePrompt(): string
    {
        return $this->negative_prompt;
    }

    public function setNegativePrompt(string $negative_prompt): void
    {
        $this->negative_prompt = $negative_prompt;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function setModel(string $model): void
    {
        $this->model = $model;
    }

    public function getSeed(): int
    {
        return $this->seed;
    }

    public function setSeed(int $seed): void
    {
        $this->seed = $seed;
    }

    public function getSteps(): int
    {
        return $this->steps;
    }

    public function setSteps(int $steps): void
    {
        $this->steps = $steps;
    }

    public function getCfgScale(): int
    {
        return $this->cfg_scale;
    }

    public function setCfgScale(int $cfg_scale): void
    {
        $this->cfg_scale = $cfg_scale;
    }

    public function getSampler(): string
    {
        return $this->sampler;
    }

    public function setSampler(string $sampler): void
    {
        $this->sampler = $sampler;
    }

    public function getNsfwFlag(): bool
    {
        return $this->nsfw_flag;
    }

    public function setNsfwFlag(bool $nsfw_flag): void
    {
        $this->nsfw_flag = $nsfw_flag;
    }

    public function getNsfwReason(): ?string
    {
        return $this->nsfw_reason;
    }

    public function setNsfwReason(?string $nsfw_reason): void
    {
        $this->nsfw_reason = $nsfw_reason;
    }

    public function getNsfwScore(): bool
    {
        return $this->nsfw_score;
    }

    public function setNsfwScore(bool $nsfw_score): void
    {
        $this->nsfw_score = $nsfw_score;
    }

    public function getIndexedAt(): int
    {
        return $this->indexed_at;
    }

    public function setIndexedAt(int $indexed_at): void
    {
        $this->indexed_at = $indexed_at;
    }

}
