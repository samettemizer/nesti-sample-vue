<?php

namespace App\Domains\Announcements\RepositoryContract;

interface AnnouncementsRepository
{
    /**
     * @param array{apartmentId: string, title: string, content: string, publishedOn?: string|null, expiresOn?: string|null} $input
     * @return array{id: string, apartmentId: string, title: string, content: string, publishedOn: string, expiresOn?: string, isActive: bool, createdAt: string}
     */
    public function createAnnouncement(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string, activeOnly?: bool|string|int|null, search?: string|null, publishedFrom?: string|null, publishedTo?: string|null, page?: int|numeric-string|null, pageSize?: int|numeric-string|null, sortBy?: 'publishedOn'|'title'|'createdAt'|''|null, sortDirection?: 'asc'|'desc'|''|null} $input
     * @return array{
     *     items: list<array{id: string, apartmentId: string, title: string, content: string, publishedOn: string, expiresOn?: string, isActive: bool, createdAt: string}>,
     *     totalCount: int, page: int, pageSize: int, totalPages: int
     * }
     */
    public function listAnnouncements(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string, announcementId: string, title: string, content: string, publishedOn: string, expiresOn?: string|null, isActive?: bool|0|1|'0'|'1'} $input
     * @return array{id: string, apartmentId: string, title: string, content: string, publishedOn: string, expiresOn?: string, isActive: bool}
     */
    public function updateAnnouncement(string $actorId, array $input): array;

    /**
     * @param array{apartmentId: string, announcementId: string} $input
     * @return array{announcementId: string}
     */
    public function deleteAnnouncement(string $actorId, array $input): array;
}
