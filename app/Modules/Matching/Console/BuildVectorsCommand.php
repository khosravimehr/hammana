<?php

namespace App\Modules\Matching\Console;

use App\Modules\Matching\Assessment\VectorRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BuildVectorsCommand extends Command
{
    protected $signature = 'compatibility:build-vectors';

    protected $description = 'Compile every member\'s answers for scoring now (after a deploy or a bank change), instead of on first use';

    public function handle(VectorRepository $vectors): int
    {
        $ids = DB::table('member_answers')->distinct()->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id);
        $bar = $this->output->createProgressBar($ids->count());
        foreach ($ids->chunk(500) as $chunk) {
            $vectors->forUsers($chunk->values()->all());
            $bar->advance($chunk->count());
        }
        $bar->finish();
        $this->newLine();
        $this->info($ids->count().' members compiled.');

        return self::SUCCESS;
    }
}
