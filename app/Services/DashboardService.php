<?php

namespace App\Services;

use App\Repositories\AnalyticsRepository;
use App\Repositories\DesignRepository;
use App\Repositories\ContactMessageRepository;
use Illuminate\Support\Facades\Cache;

class DashboardService
{
    protected $analyticsRepository;
    protected $designRepository;
    protected $messageRepository;

    public function __construct(
        AnalyticsRepository $analyticsRepository,
        DesignRepository $designRepository,
        ContactMessageRepository $messageRepository
    ) {
        $this->analyticsRepository = $analyticsRepository;
        $this->designRepository = $designRepository;
        $this->messageRepository = $messageRepository;
    }

    public function getDashboardStats(): array
    {
        // Cache heavy queries
        $activeUsers = Cache::remember('dashboard.active_users', 60, function () {
            return $this->analyticsRepository->getActiveUsersCount();
        });

        $topSections = Cache::remember('dashboard.top_sections', 3600, function () {
            return $this->analyticsRepository->getTopSections(5);
        });

        return [
            'designsCount'        => $this->designRepository->countAll(),
            'activeDesignsCount'  => $this->designRepository->countActive(),
            'messagesCount'       => $this->messageRepository->countAll(),
            'unreadMessagesCount' => $this->messageRepository->countUnread(),
            'activeUsers'         => $activeUsers,
            'topDesigns'          => $this->designRepository->getTopViewed(5),
            'topSections'         => $topSections,
            'recentMessages'      => $this->messageRepository->getRecent(5),
        ];
    }
}
