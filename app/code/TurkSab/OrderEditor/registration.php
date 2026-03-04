<?php
/**
 * TurkSab OrderEditor Module Registration
 *
 * @category  TurkSab
 * @package   TurkSab_OrderEditor
 */

declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(
    ComponentRegistrar::MODULE,
    'TurkSab_OrderEditor',
    __DIR__
);
