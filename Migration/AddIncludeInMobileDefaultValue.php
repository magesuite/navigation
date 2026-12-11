<?php

declare(strict_types=1);

namespace MageSuite\Navigation\Migration;

class AddIncludeInMobileDefaultValue
{
    public function __construct(
        protected \Magento\Framework\App\ResourceConnection $resourceConnection,
        protected \Magento\Store\Model\StoreManagerInterface $storeManager,
        protected \Magento\Framework\EntityManager\MetadataPool $metadataPool,
        protected \Psr\Log\LoggerInterface $logger
    ) {
    }

    public function execute(int $includeInMobileAttributeId, int $includeInDesktopAttributeId): void
    {
        $storeIds = array_keys($this->storeManager->getStores(true));
        sort($storeIds);

        foreach ($storeIds as $storeId) {
            $this->copyValuesForStore((int)$storeId, $includeInMobileAttributeId, $includeInDesktopAttributeId);
        }
    }

    protected function copyValuesForStore(int $storeId, int $includeInMobileAttributeId, int $includeInDesktopAttributeId): void
    {
        $connection = $this->resourceConnection->getConnection();
        $categoryEntityIntTable = $this->resourceConnection->getTableName('catalog_category_entity_int');
        $select = $this->getSourceValuesSelect($storeId, $includeInMobileAttributeId, $includeInDesktopAttributeId);
        $query = $connection->insertFromSelect(
            $select,
            $categoryEntityIntTable,
            ['attribute_id', 'store_id', $this->getLinkField(), 'value'],
            \Magento\Framework\DB\Adapter\AdapterInterface::INSERT_IGNORE
        );

        try {
            $connection->query($query);
        } catch (\Exception $e) {
            $this->logger->warning(sprintf('Error during AddIncludeInMobileDefaultValue::execute(): %s, storeId: %s', $e->getMessage(), $storeId));
        }
    }

    protected function getSourceValuesSelect(int $storeId, int $includeInMobileAttributeId, int $includeInDesktopAttributeId): \Magento\Framework\DB\Select
    {
        $linkField = $this->getLinkField();
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select();
        $select->from(
            ['category' => $this->resourceConnection->getTableName('catalog_category_entity')],
            [
                'attribute_id' => new \Magento\Framework\DB\Sql\Expression((string)$includeInMobileAttributeId),
                'store_id' => new \Magento\Framework\DB\Sql\Expression((string)$storeId),
                $linkField => sprintf('category.%s', $linkField),
            ]
        );
        $select->joinLeft(
            ['category_int' => $this->resourceConnection->getTableName('catalog_category_entity_int')],
            sprintf('category.%1$s = category_int.%1$s', $linkField),
            ['value' => 'category_int.value']
        );
        $select->where('category_int.attribute_id = ?', $includeInDesktopAttributeId);
        $select->where('category_int.store_id = ?', $storeId);

        return $select;
    }

    protected function getLinkField(): string
    {
        return $this->metadataPool->getMetadata(\Magento\Catalog\Api\Data\CategoryInterface::class)->getLinkField();
    }
}
