<?php

declare(strict_types=1);

namespace MarioMatzulla\Cal\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class CalendarRepository extends \MarioMatzulla\Cal\Domain\Repository\BaseRepository
{
    public function initializeObject()
    {
        parent::initializeObject();
        $this->objectType = 'MarioMatzulla\Cal\Domain\Model\Calendar';
        $this->tableName = 'tx_cal_domain_model_calendar';
    }

    public function findPublicCalendarList()
    {
        $query = $this->createQuery();
        $conditions = [ ];
        $conditions [] = $query->logicalAnd($query->equals('owner', 0));
        return $query->matching($query->logicalAnd(...$conditions))->execute(false);
    }

    public function findByUids(string $uids)
    {
        $uidList = array_values(array_filter(array_map('intval', explode(',', $uids)), static fn(int $uid): bool => $uid > 0));
        if ($uidList === []) {
            return [];
        }
        $queryBuilder = $this->getQueryBuilder();
        return $queryBuilder->select('*')
            ->from($this->tableName)
            ->where(
                $queryBuilder->expr()->eq('deleted', 0),
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uidList, Connection::PARAM_INT_ARRAY)),
            )
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * Visible calendars that can be subscribed in a plugin (calendar filter of the plugin):
     * the given calendars, otherwise all calendars of the storage folders (all calendars without storage folders),
     * without the excluded ones and without external calendars (their events have no iCalendar data,
     * the source can be subscribed directly). Ordered by title.
     *
     * @param array<int> $uids calendars to show, empty: all
     * @param array<int> $excludedUids calendars not to show
     * @param array<int> $pageIds storage folders, only used without $uids
     * @return list<array<string, mixed>>
     */
    public function findForFeeds(array $uids, array $excludedUids = [], array $pageIds = []): array
    {
        $queryBuilder = $this->getQueryBuilder();
        $conditions = [$queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))];
        if ($uids !== []) {
            $conditions[] = $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter(array_map('intval', $uids), Connection::PARAM_INT_ARRAY));
        } elseif ($pageIds !== []) {
            $conditions[] = $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter(array_map('intval', $pageIds), Connection::PARAM_INT_ARRAY));
        }
        if ($excludedUids !== []) {
            $conditions[] = $queryBuilder->expr()->notIn('uid', $queryBuilder->createNamedParameter(array_map('intval', $excludedUids), Connection::PARAM_INT_ARRAY));
        }
        $queryBuilder->select('*')->from($this->tableName)->where(...$conditions);
        return array_values($queryBuilder->orderBy('title')->addOrderBy('uid')->executeQuery()->fetchAllAssociative());
    }

    public function touch(int $calendarId)
    {
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder
        ->update($this->tableName)
        ->set('tstamp', time())
        ->where(
            $queryBuilder->expr()->eq('uid', $calendarId),
        )
            ->executeStatement();
    }

    public function updateMd5(int $calendarId, string $md5): void
    {
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder
            ->update($this->tableName)
            ->set('md5', $md5)
            ->set('tstamp', time())
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($calendarId, Connection::PARAM_INT)))
            ->executeStatement();
    }

    public function findRawByUid(int $calendarId): ?array
    {
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder->select('*')->from($this->tableName)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($calendarId, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row ?: null;
    }

    private function getQueryBuilder()
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($this->tableName);
    }

}
