<?php

declare(strict_types=1);

namespace TurkSab\OrderEditor\Ui\Component\DataProvider;

use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\ReportingInterface;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use TurkSab\OrderEditor\Model\ResourceModel\EditHistory\CollectionFactory;

/**
 * Data provider for the order edit history listing UI component.
 */
class EditHistoryDataProvider extends DataProvider
{
    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param ReportingInterface $reporting
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param RequestInterface $request
     * @param FilterBuilder $filterBuilder
     * @param CollectionFactory $collectionFactory
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        ReportingInterface $reporting,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        RequestInterface $request,
        FilterBuilder $filterBuilder,
        private readonly CollectionFactory $collectionFactory,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct(
            $name,
            $primaryFieldName,
            $requestFieldName,
            $reporting,
            $searchCriteriaBuilder,
            $request,
            $filterBuilder,
            $meta,
            $data
        );
    }

    /**
     * Get data for the edit history listing.
     *
     * @return array
     */
    public function getData(): array
    {
        $collection = $this->collectionFactory->create();

        $orderId = (int) $this->request->getParam('order_id');
        if ($orderId) {
            $collection->addFieldToFilter('order_id', $orderId);
        }

        $collection->setOrder('created_at', 'DESC');

        $items = [];
        foreach ($collection as $item) {
            $items[] = $item->getData();
        }

        return [
            'totalRecords' => $collection->getSize(),
            'items' => $items,
        ];
    }
}
