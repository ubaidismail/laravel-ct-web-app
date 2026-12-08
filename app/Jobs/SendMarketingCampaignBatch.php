<?php

namespace App\Jobs;

use App\Services\MarketingCampaignSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendMarketingCampaignBatch implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 75;

    /**
     * @param  list<int>  $recipientIds
     */
    public function __construct(public array $recipientIds) {}

    public function handle(MarketingCampaignSender $sender): void
    {
        $sender->processBatch($this->recipientIds);
    }
}
