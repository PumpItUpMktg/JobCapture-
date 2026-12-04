<?php

namespace App\Console\Commands;

use App\Media\MediaMover;
use App\Models\Account;
use App\Support\CurrentSite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Give one client company its own R2 bucket. The bucket must already exist in the same Cloudflare account (the
 * app's R2 credentials must reach it) with its public address connected. Everything in the client's folder is
 * copied over under the same keys, then the client switches to the new bucket; the old copies stay until
 * `jobcapture:media-cleanup-moved`. With --republish the client's live jobs are re-pushed with the new links.
 */
class AssignMediaBucketCommand extends Command
{
    protected $signature = 'jobcapture:media-bucket {account : Account id} {bucket : The new bucket name} {url : Its public address, e.g. https://media.client.com} {--execute} {--republish}';

    protected $description = 'Move one client to a dedicated R2 bucket (copies its folder, keeps old copies).';

    public function handle(MediaMover $mover): int
    {
        CurrentSite::clear();
        $account = Account::query()->find((string) $this->argument('account'));
        if ($account === null) {
            $this->error('No such account.');

            return self::FAILURE;
        }

        $url = rtrim((string) $this->argument('url'), '/');
        if (! str_starts_with($url, 'https://')) {
            $this->error('The public address must start with https://');

            return self::FAILURE;
        }

        $execute = (bool) $this->option('execute');
        $result = $mover->moveAccountToBucket($account, (string) $this->argument('bucket'), $url, $execute);
        if ($result === null) {
            $this->error('This client still has files outside its folder. Run jobcapture:media-move-to-client-folders --account='.$account->id.' --execute first.');

            return self::FAILURE;
        }

        $this->info(($execute ? 'Copied' : 'Would copy')." {$result['moved']} file(s) to bucket {$this->argument('bucket')}".($execute ? '; the client now uses it.' : '.'));

        if ($execute && $this->option('republish') && $result['sites'] !== []) {
            Artisan::call('jobcapture:republish-live', ['--site' => $result['sites'], '--execute' => true], $this->output);
        }

        return self::SUCCESS;
    }
}
