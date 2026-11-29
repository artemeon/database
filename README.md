
# Artemeon DBAL

The following matrix shows the Branch to AGP version mapping 

| Branch  | AGP  |
|---------|------|
| `4.0.x` | 11.0 |
| `3.0.x` | 10.0 |
| `0.2.x` | 9.0  |

## Query builder

`Connection::createQueryBuilder()` returns a [Doctrine DBAL QueryBuilder](https://www.doctrine-project.org/projects/doctrine-dbal/en/4.2/reference/query-builder.html)
whose queries run through the existing Artemeon connection (same driver, same transaction):

```php
$qb = $connection->createQueryBuilder();
$rows = $qb
    ->select('title', 'year')
    ->from('books')
    ->where($qb->expr()->in('id', ':ids'))
    ->setParameter('ids', ['b-1', 'b-3'], ArrayParameterType::STRING)
    ->setMaxResults(10)
    ->executeQuery()
    ->fetchAllAssociative();
```

Works with the `mysqli`, `postgres` and `sqlite3` drivers. `lastInsertId()` is not supported.
A runnable demo lives in [`examples/query_builder_sqlite.php`](examples/query_builder_sqlite.php).
