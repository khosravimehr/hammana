<?php

namespace App\Modules\Questionnaires\Console;

use Database\Seeders\Bank\QuestionBankInstaller;
use Illuminate\Console\Command;

class InstallBankCommand extends Command
{
    protected $signature = 'questionnaires:install-bank';

    protected $description = 'Install the compatibility question bank (domains, 280 questions, basic questionnaire) without overwriting administrators\' changes';

    public function handle(QuestionBankInstaller $installer): int
    {
        $done = $installer->install();
        foreach ($done as $line) {
            $this->line('  • '.$line);
        }
        $this->info($done === [] ? 'The question bank is already installed.' : 'Question bank installed.');

        return self::SUCCESS;
    }
}
