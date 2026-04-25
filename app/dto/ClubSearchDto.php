<?php

namespace app\dto;

use support\Request;

class ClubSearchDto
{
    public function __construct(
        public int $pageIndex = 0,
        public int $pageSize = 20,
        public string $title = '',
        public string $authCode = '',
        public int $id = 0,
        public mixed $isSign = null,
        public string $version = '',
        public ?int $clubType = null,
        public int $isOwe = 0,
        public ?int $isExpire = null,
        public ?int $isVersionMgV3 = null,
        public string $versionMg = '',
        public int $isCustomMini = -1,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $clubType = $request->post('clubType');
        $isExpire = $request->post('isExpire');
        $isVersionMgV3 = $request->post('isVersionMgV3');

        return new self(
            pageIndex: max(0, (int) $request->post('pageIndex', 0)),
            pageSize: max(1, min(100, (int) $request->post('pageSize', 20))),
            title: trim((string) $request->post('title', '')),
            authCode: trim((string) $request->post('authCode', '')),
            id: (int) $request->post('id', 0),
            isSign: $request->post('isSign'),
            version: trim((string) $request->post('version', '')),
            clubType: $clubType !== null && $clubType !== '' ? (int) $clubType : null,
            isOwe: (int) $request->post('isOwe', 0),
            isExpire: $isExpire !== null && $isExpire !== '' ? (int) $isExpire : null,
            isVersionMgV3: $isVersionMgV3 !== null && $isVersionMgV3 !== '' ? (int) $isVersionMgV3 : null,
            versionMg: trim((string) $request->post('versionMg', $request->get('versionMg', ''))),
            isCustomMini: (int) $request->post('isCustomMini', -1),
        );
    }

    public function offset(): int
    {
        return $this->pageIndex * $this->pageSize;
    }

    public function hasTitle(): bool
    {
        return $this->title !== '';
    }

    public function hasAuthCode(): bool
    {
        return $this->authCode !== '';
    }

    public function hasId(): bool
    {
        return $this->id !== 0;
    }

    public function hasVersion(): bool
    {
        return $this->version !== '';
    }

    public function hasClubType(): bool
    {
        return $this->clubType !== null;
    }

    public function hasExpireFilter(): bool
    {
        return $this->isExpire !== null;
    }

    public function hasVersionMgV3Filter(): bool
    {
        return $this->isVersionMgV3 !== null;
    }

    public function hasVersionMg(): bool
    {
        return $this->versionMg !== '';
    }

    public function shouldFilterCustomMini(): bool
    {
        return $this->isCustomMini >= 0;
    }
}
