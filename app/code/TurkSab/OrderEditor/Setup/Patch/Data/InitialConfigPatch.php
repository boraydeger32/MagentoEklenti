<?php
declare(strict_types=1);

namespace TurkSab\OrderEditor\Setup\Patch\Data;

use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class InitialConfigPatch implements DataPatchInterface
{
    private const CONFIG_PATH_PREFIX = 'turksab_ordereditor/';

    /**
     * @var ModuleDataSetupInterface
     */
    private ModuleDataSetupInterface $moduleDataSetup;

    /**
     * @var WriterInterface
     */
    private WriterInterface $configWriter;

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param WriterInterface $configWriter
     */
    public function __construct(
        ModuleDataSetupInterface $moduleDataSetup,
        WriterInterface $configWriter
    ) {
        $this->moduleDataSetup = $moduleDataSetup;
        $this->configWriter = $configWriter;
    }

    /**
     * @inheritdoc
     */
    public function apply(): self
    {
        $this->moduleDataSetup->getConnection()->startSetup();

        $defaults = [
            'general/enabled' => '1',
            'general/allowed_statuses' => 'pending,processing,holded',
            'history/retention_days' => '365',
            'notification/enabled' => '0',
            'notification/template' => 'turksab_ordereditor_notification_template',
        ];

        foreach ($defaults as $path => $value) {
            $this->configWriter->save(
                self::CONFIG_PATH_PREFIX . $path,
                $value
            );
        }

        $this->moduleDataSetup->getConnection()->endSetup();

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
