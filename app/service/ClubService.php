<?php

namespace app\service;

use app\dto\ClubSearchDto;
use app\repository\ClubRepository;

class ClubService
{
    public function __construct(private ?ClubRepository $clubRepository = null)
    {
        $this->clubRepository ??= new ClubRepository();
    }

    /**
     * 获取俱乐部分页列表。
     *
     * Service 负责业务编排：
     * - 决定是否要额外查询“小程序俱乐部 ID”
     * - 组合列表与总数
     * - 将底层字段整理成接口层更稳定的返回结构
     */
    public function getList(ClubSearchDto $searchDto): array
    {
        $customMiniClubIds = $searchDto->shouldFilterCustomMini()
            ? $this->clubRepository->getCustomMiniClubIds()
            : [];

        $list = $this->clubRepository->getList($searchDto, $customMiniClubIds);
        $total = $this->clubRepository->getTotal($searchDto, $customMiniClubIds);

        return [
            'list' => $this->normalizeList($list),
            'total' => $total,
        ];
    }

    /**
     * 将存储层返回的数据整理成接口输出结构。
     *
     * 这里保留旧接口兼容行为：
     * - 对外使用 clubType
     * - 底层 type 字段不再直接返回
     */
    protected function normalizeList(array $list): array
    {
        foreach ($list as &$item) {
            if (isset($item['type']) && !isset($item['clubType'])) {
                $item['clubType'] = $item['type'];
            }
            unset($item['type']);
        }
        unset($item);

        return $list;
    }
}
