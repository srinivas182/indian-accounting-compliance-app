<?php

declare(strict_types=1);

namespace App\Modules\Notices\Http;

use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Notices\Notices;
use Illuminate\Http\JsonResponse;

final readonly class NoticeController
{
    public function __construct(private Notices $notices, private CurrentMember $member) {}

    public function index(): JsonResponse
    {
        return response()->json(['notices' => $this->notices->for($this->member->userId())]);
    }

    public function hide(string $company, string $id): JsonResponse
    {
        $this->notices->hide($this->member->userId(), $id);

        return $this->index();
    }
}
