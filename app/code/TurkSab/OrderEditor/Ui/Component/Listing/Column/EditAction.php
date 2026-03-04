<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Ui\Component\Listing\Column;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use TurkSab\OrderEditor\Model\Config\ModuleConfig;

/**
 * Edit action column for the sales order grid.
 */
class EditAction extends Column
{
    private const EDIT_URL_PATH = 'turksab_ordereditor/order/edit';

    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param UrlInterface $urlBuilder
     * @param ModuleConfig $moduleConfig
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        private readonly ModuleConfig $moduleConfig,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * Prepare data source with edit action URLs.
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        if (!$this->moduleConfig->isEnabled()) {
            return $dataSource;
        }

        foreach ($dataSource['data']['items'] as &$item) {
            if (!isset($item['entity_id'])) {
                continue;
            }

            $status = $item['status'] ?? '';
            if (!$this->moduleConfig->isStatusAllowed($status)) {
                continue;
            }

            $item[$this->getData('name')] = [
                'edit' => [
                    'href' => $this->urlBuilder->getUrl(
                        self::EDIT_URL_PATH,
                        ['order_id' => $item['entity_id']]
                    ),
                    'label' => __('Edit Order'),
                ],
            ];
        }

        return $dataSource;
    }
}
