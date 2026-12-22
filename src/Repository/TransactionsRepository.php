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
use Tpay\Util\TransactionStatus;

class TransactionsRepository
{
    public const TABLE = 'tpay_transaction';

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
     * @throws BaseException|RepositoryException
     */
    public function getTransactionIdByOrderId($orderId)
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('transaction_id')
            ->from($this->dbPrefix . self::TABLE, 't')
            ->andWhere('t.order_id = :orderId')
            ->setParameter('orderId', (int) $orderId);

        return $this->repositoryQueryHandler->execute($qb, 'Error get transaction by order id', 'fetchColumn');
    }

    /**
     * @throws BaseException|RepositoryException
     */
    public function getTransactionByOrderId($orderId)
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('*')
            ->from($this->dbPrefix . self::TABLE, 't')
            ->andWhere('t.order_id = :orderId')
            ->setParameter('orderId', (int) $orderId);

        return $this->repositoryQueryHandler->execute($qb, 'Error get transaction by transaction id', 'fetch');
    }

    /**
     * @param int[] $qualifyingStateIds
     *
     * @throws BaseException|RepositoryException
     */
    public function getTransactionsQualifiedToCancel($timegapInDays, ?int $shopId = null, array $qualifyingStateIds = [])
    {
        $date = new \DateTime('now -' . ((int) $timegapInDays) . ' days');
        $dateMin = clone $date;
        $dateMin->modify('-30 days');
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('DISTINCT o.id_order, o.valid, o.current_state, t.transaction_id')
            ->from($this->dbPrefix . self::TABLE, 't')
            ->join('t', $this->dbPrefix . 'orders', 'o', 't.order_id = o.id_order')
            ->andWhere('o.date_add >= :dateMin')
            ->andWhere('o.date_add <= :dateMax')
            ->andWhere('o.valid = 0')
            ->andWhere('t.status = :pendingStatus')
            ->setParameter('dateMin', $dateMin->format('Y-m-d 00:00:00'))
            ->setParameter('dateMax', $date->format('Y-m-d H:i:s'))
            ->setParameter('pendingStatus', 'pending');

        if (null !== $shopId && $shopId > 0) {
            $qb->andWhere('o.id_shop = :shopId')
               ->setParameter('shopId', $shopId);
        }

        $cleanStateIds = array_values(array_unique(array_filter(array_map('intval', $qualifyingStateIds), static function (int $id): bool {
            return $id > 0;
        })));
        if (!empty($cleanStateIds)) {
            $qb->andWhere('o.current_state IN (' . implode(',', $cleanStateIds) . ')');
        }

        return $this->repositoryQueryHandler->execute($qb, 'Error get transaction qualified to cancel', 'fetchAll');
    }

    /**
     * @throws BaseException|RepositoryException
     */
    public function updateTransaction($orderId, $oldTransactionId, $crc, $transactionId, $paymentType)
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->update($this->dbPrefix . self::TABLE)
            ->set('crc', ':crc')
            ->set('transaction_id', ':transactionId')
            ->set('payment_type', ':paymentType')
            ->andWhere('order_id = :orderId')
            ->andWhere('transaction_id = :oldTransactionId')
            ->setParameter('crc', $crc)
            ->setParameter('transactionId', $transactionId)
            ->setParameter('paymentType', $paymentType)
            ->setParameter('orderId', $orderId)
            ->setParameter('oldTransactionId', $oldTransactionId);

        $this->repositoryQueryHandler->execute($qb, 'Update transaction status error');
    }

    /**
     * @throws BaseException|RepositoryException
     */
    public function getSurchargeValueByOrderId($orderId)
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('surcharge')
            ->from($this->dbPrefix . self::TABLE, 't')
            ->andWhere('t.order_id = :orderId')
            ->setParameter('orderId', (int) $orderId);

        return $this->repositoryQueryHandler->execute($qb, 'Error get surcharge by order id', 'fetchColumn');
    }

    /**
     * @throws BaseException|RepositoryException
     */
    public function getTransactionByCrc($crc)
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('*')
            ->from($this->dbPrefix . self::TABLE, 't')
            ->andWhere('t.crc = :crc')
            ->setParameter('crc', $crc);

        return $this->repositoryQueryHandler->execute($qb, 'Error get transaction by crc', 'fetch');
    }

    /**
     * @throws BaseException|RepositoryException
     */
    public function getTransactionByTransactionId($transactionId)
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('*')
            ->from($this->dbPrefix . self::TABLE, 't')
            ->andWhere('t.transaction_id = :transactionId')
            ->setParameter('transactionId', $transactionId);

        return $this->repositoryQueryHandler->execute($qb, 'Error get transaction by transaction id', 'fetch');
    }

    /**
     * @throws BaseException|RepositoryException
     */
    public function getPaymentType($orderId)
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('payment_type')
            ->from($this->dbPrefix . self::TABLE, 'r')
            ->andWhere('r.order_id = :orderId')
            ->setParameter('orderId', (int) $orderId);

        return $this->repositoryQueryHandler->execute($qb, 'Error get payment type', 'fetchColumn');
    }

    public function getOrderStatusHistory($orderId): array
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->addSelect('id_order_state')
            ->from($this->dbPrefix . 'order_history', 'cc')
            ->andWhere('cc.id_order = :orderId')
            ->setParameter('orderId', $orderId);

        $rows = $qb->execute()->fetchAll();

        $statuses = [];
        foreach ($rows as $value) {
            foreach ($value as $statusID) {
                $statuses[] = $statusID;
            }
        }

        return $statuses;
    }

    /**
     * Saves the transaction of an order. The crc is unique (upgrade 2.0.0): a new transaction with the crc of an
     * existing pending row (retry with TPAY_CRC_FORM = order_id) replaces its data; a row in a final status is kept.
     *
     * @throws BaseException
     */
    public function processCreateTransaction($orderId, $crc, $transactionId, $type, $registerUser, $surcharge, $status): void
    {
        // assignments are evaluated in order: `status` is the last one, the conditions above see the old value
        $sql = 'INSERT INTO `' . $this->dbPrefix . self::TABLE . '`'
            . ' (`order_id`, `crc`, `transaction_id`, `payment_type`, `register_user`, `surcharge`, `status`)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE'
            . ' `order_id` = IF(`status` = \'pending\', VALUES(`order_id`), `order_id`),'
            . ' `transaction_id` = IF(`status` = \'pending\', VALUES(`transaction_id`), `transaction_id`),'
            . ' `payment_type` = IF(`status` = \'pending\', VALUES(`payment_type`), `payment_type`),'
            . ' `register_user` = IF(`status` = \'pending\', VALUES(`register_user`), `register_user`),'
            . ' `surcharge` = IF(`status` = \'pending\', VALUES(`surcharge`), `surcharge`),'
            . ' `status` = IF(`status` = \'pending\', VALUES(`status`), `status`)';

        $this->executeWrite($sql, [
            (int) $orderId,
            (string) $crc,
            (string) $transactionId,
            (string) $type,
            (int) $registerUser,
            (float) $surcharge,
            (string) $status,
        ]);
    }

    /**
     * Saves the row only when there is none for the crc (missing row recovered from a notification);
     * an existing row, e.g. saved by a concurrent request, is not changed.
     *
     * @throws BaseException
     */
    public function insertTransactionIfMissing(int $orderId, string $crc, string $transactionId, string $type): void
    {
        $sql = 'INSERT INTO `' . $this->dbPrefix . self::TABLE . '`'
            . ' (`order_id`, `crc`, `transaction_id`, `payment_type`, `register_user`, `surcharge`, `status`)'
            . ' VALUES (?, ?, ?, ?, 0, 0, ?)'
            . ' ON DUPLICATE KEY UPDATE `id` = `id`';

        $this->executeWrite($sql, [$orderId, $crc, $transactionId, $type, TransactionStatus::PENDING]);
    }

    /**
     * Update transaction status
     *
     * @throws RepositoryException
     * @throws BaseException
     */
    public function updateTransactionStatus(string $crc, string $status): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->update($this->dbPrefix . self::TABLE)
            ->set('status', ':status')
            ->andWhere('crc = :crc')
            ->setParameter('status', $status)
            ->setParameter('crc', $crc);
        $this->repositoryQueryHandler->execute($qb, 'Update transaction status error');
    }

    /**
     * Atomic transition pending -> $status; true only for the request that changed the row.
     *
     * @throws BaseException
     */
    public function claimPendingTransition(string $crc, string $status): bool
    {
        return $this->claimTransition($crc, $status, [TransactionStatus::PENDING]);
    }

    /**
     * Atomic transition of the status: true only for the request that changed the row
     * (a repeated or concurrent notification gets false).
     *
     * @param string[] $fromStatuses
     *
     * @throws BaseException
     */
    public function claimTransition(string $crc, string $status, array $fromStatuses): bool
    {
        if ([] === $fromStatuses) {
            return false;
        }

        $sql = 'UPDATE `' . $this->dbPrefix . self::TABLE . '` SET `status` = ? WHERE `crc` = ? AND `status` IN ('
            . implode(', ', array_fill(0, count($fromStatuses), '?')) . ')';
        $params = array_merge([$status, $crc], array_values($fromStatuses));

        return $this->executeWrite($sql, $params) > 0;
    }

    /**
     * Undoes a claimed transition when processing it failed, so the retried notification can claim it again.
     *
     * @throws BaseException
     */
    public function revertStatusTransition(string $crc, string $fromStatus, string $toStatus): bool
    {
        $sql = 'UPDATE `' . $this->dbPrefix . self::TABLE . '` SET `status` = ? WHERE `crc` = ? AND `status` = ?';

        return $this->executeWrite($sql, [$toStatus, $crc, $fromStatus]) > 0;
    }

    /**
     * Update transaction status
     *
     * @throws RepositoryException
     * @throws BaseException
     */
    public function updateTransactionStatusByTransactionId(string $transactionId, string $status): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->update($this->dbPrefix . self::TABLE)
            ->set('status', ':status')
            ->andWhere('transaction_id = :transaction_id')
            ->setParameter('status', $status)
            ->setParameter('transaction_id', $transactionId);
        $this->repositoryQueryHandler->execute($qb, 'Update transaction status error');
    }

    /**
     * @throws BaseException
     * @throws RepositoryException
     */
    public function setTransactionOrderId(string $transactionId, int $orderId): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->update($this->dbPrefix . self::TABLE)
            ->set('order_id', ':orderId')
            ->andWhere('transaction_id = :transactionId')
            ->setParameter('orderId', $orderId)
            ->setParameter('transactionId', $transactionId);
        $this->repositoryQueryHandler->execute($qb, 'Update transaction order id error');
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
