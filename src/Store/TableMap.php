<?php

namespace Hgabka\NotificationBundle\Store;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\MappingException;

/**
 * The names of a table and its columns as Doctrine knows them (a project may prefix or rename them).
 */
final readonly class TableMap
{
    /**
     * @param array<string, string> $columns by the name of the field
     */
    private function __construct(public string $name, private array $columns)
    {
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @throws Exception
     * @throws MappingException
     */
    public static function of(EntityManagerInterface $manager, ClassMetadata $metadata): self
    {
        $columns = [];
        foreach ($metadata->getFieldNames() as $field) {
            $columns[$field] = $metadata->getColumnName($field);
        }
        foreach ($metadata->getAssociationNames() as $association) {
            $columns[$association] = $metadata->getSingleAssociationJoinColumnName($association);
        }
        $platform = $manager->getConnection()->getDatabasePlatform();

        return new self($manager->getConfiguration()->getQuoteStrategy()->getTableName($metadata, $platform), $columns);
    }

    public function column(string $field): string
    {
        return $this->columns[$field];
    }

    /**
     * @param array<string, mixed> $values by field
     *
     * @return array<string, mixed> the same by column
     */
    public function row(array $values): array
    {
        $row = [];
        foreach ($values as $field => $value) {
            $row[$this->column($field)] = $value;
        }

        return $row;
    }

    /**
     * Columns to select, each under the lower case name of its field.
     */
    public function select(string $alias, string ...$fields): string
    {
        return implode(', ', array_map(fn (string $field): string => sprintf('%s.%s AS %s', $alias, $this->column($field), strtolower($field)), $fields));
    }
}
