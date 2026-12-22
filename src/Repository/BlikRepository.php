<?php
/**
 * @author Krajowy Integrator Płatności S.A.
 * @copyright Krajowy Integrator Płatności S.A.
 * @license MIT
 *
 * Copyright (c) 2026 Krajowy Integrator Płatności S.A.
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

declare(strict_types=1);

namespace Tpay\Repository;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Doctrine\DBAL\Connection;
use Tpay\Exception\BaseException;
use Tpay\Exception\RepositoryException;
use Tpay\Handler\RepositoryQueryHandler;

class BlikRepository
{
    public const TABLE = 'tpay_blik';

    /** @var Connection the Database connection */
    private $connection;

    /** @var RepositoryQueryHandler */
    private $repositoryQueryHandler;

    /** @var string the Database prefix */
    private $dbPrefix;

    public function __construct(Connection $connection, RepositoryQueryHandler $repositoryQueryHandler, string $dbPrefix)
    {
        $this->connection = $connection;
        $this->repositoryQueryHandler = $repositoryQueryHandler;
        $this->dbPrefix = $dbPrefix;
    }

    /**
     * The newest active alias of the customer.
     *
     * @throws RepositoryException
     * @throws BaseException
     */
    public function getBlikAliasIdByUserId($userId)
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('alias')
            ->from($this->dbPrefix . self::TABLE, 't')
            ->andWhere('t.user_id = :userId')
            ->andWhere('t.active = 1')
            ->orderBy('t.id', 'DESC')
            ->setMaxResults(1)
            ->setParameter('userId', (int) $userId);

        return $this->repositoryQueryHandler->execute($qb, 'Get blik Alias', 'fetchColumn');
    }

    /**
     * Saves a registered alias once: an alias already known (also an unregistered one) is not saved again,
     * so a repeated ALIAS_REGISTER cannot restore an alias removed in Tpay.
     *
     * @return bool true when the alias was saved
     *
     * @throws BaseException
     */
    public function saveBlikAlias(int $userId, string $alias): bool
    {
        if ($this->aliasExists($alias)) {
            return false;
        }

        $this->executeWrite(
            'INSERT INTO `' . $this->dbPrefix . self::TABLE . '` (`user_id`, `alias`, `active`) VALUES (?, ?, 1)',
            [$userId, $alias]
        );

        return true;
    }

    /**
     * Marks the alias as unregistered (the row is kept, see saveBlikAlias()).
     *
     * @throws BaseException
     */
    public function removeBlikAlias(int $userId, string $alias): void
    {
        if (!$this->aliasExists($alias)) {
            // unregistration before registration: remembered, a later ALIAS_REGISTER of the alias is ignored
            $this->executeWrite(
                'INSERT INTO `' . $this->dbPrefix . self::TABLE . '` (`user_id`, `alias`, `active`) VALUES (?, ?, 0)',
                [$userId, $alias]
            );

            return;
        }

        $this->executeWrite(
            'UPDATE `' . $this->dbPrefix . self::TABLE . '` SET `active` = 0 WHERE `user_id` = ? AND `alias` = ?',
            [$userId, $alias]
        );
    }

    /**
     * @throws BaseException
     */
    private function aliasExists(string $alias): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('id')
            ->from($this->dbPrefix . self::TABLE, 't')
            ->andWhere('t.alias = :alias')
            ->setMaxResults(1)
            ->setParameter('alias', $alias);

        return !empty($this->repositoryQueryHandler->execute($qb, 'Get blik Alias', 'fetchColumn'));
    }

    /**
     * @throws BaseException
     */
    private function executeWrite(string $sql, array $params): int
    {
        try {
            if (method_exists($this->connection, 'executeStatement')) {
                $affectedRows = $this->connection->executeStatement($sql, $params);
            } else {
                // @phpstan-ignore-next-line DBAL 2 (PrestaShop 1.7)
                $affectedRows = $this->connection->executeUpdate($sql, $params);
            }
        } catch (\Exception $exception) {
            \PrestaShopLogger::addLog($exception->getMessage(), 3);
            throw new BaseException($exception->getMessage());
        }

        return (int) $affectedRows;
    }
}
