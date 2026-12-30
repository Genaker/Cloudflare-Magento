<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Console;

use CloudFlare\Plugin\Model\Config;
use CloudFlare\Plugin\Model\Rules;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** For a deployment where the settings come from env.php or config:set, not from the admin panel */
class RulesCommand extends Command
{
    public function __construct(private Config $config, private Rules $rules, private State $state)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('cloudflare:rules')->setDescription('Sets the cache rules of the shop in Cloudflare as the configuration says');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->config->hasKeys()) {
            $output->writeln('<error>The zone ID or the API token is not set.</error>');

            return Command::FAILURE;
        }
        try {
            $count = $this->state->emulateAreaCode(Area::AREA_ADMINHTML, [$this->rules, 'apply']);
        } catch (\RuntimeException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
        $output->writeln($count ? 'The cache rules are set in Cloudflare.' : 'Cloudflare has no cache rules of this shop.');

        return Command::SUCCESS;
    }
}
