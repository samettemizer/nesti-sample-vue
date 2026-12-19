<?php

namespace App\Domains\Announcements\Repository;

use App\Domains\Announcements\Models\Announcement;
use App\Domains\Announcements\RepositoryContract\AnnouncementsRepository;
use App\Enums\ErrorType;
use App\Support\Api;
use Illuminate\Support\Str;

class AnnouncementsEloquent implements AnnouncementsRepository
{
    public function createAnnouncement(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $announcement = Announcement::create([
            'Id' => (string) Str::uuid(), 'ApartmentId' => $input['apartmentId'],
            'Title' => trim($input['title']), 'Content' => trim($input['content']),
            'PublishedOn' => $input['publishedOn'] ?? now('UTC')->toDateString(),
            'ExpiresOn' => $input['expiresOn'] ?? null, 'IsActive' => true,
            'CreatedByUserId' => $actorId, 'CreatedAt' => now('UTC'),
        ]);

        return $this->row($announcement);
    }

    public function listAnnouncements(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $query = Announcement::where('ApartmentId', $input['apartmentId']);
        if (filter_var($input['activeOnly'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->published();
        }
        $search = trim((string) ($input['search'] ?? ''));
        if ($search !== '') {
            // Grouped so the OR cannot escape the ApartmentId condition.
            $query->where(fn ($q) => $q->where('Title', 'ILIKE', "%{$search}%")
                ->orWhere('Content', 'ILIKE', "%{$search}%"));
        }
        if (($input['publishedFrom'] ?? '') !== '') {
            $query->where('PublishedOn', '>=', $input['publishedFrom']);
        }
        if (($input['publishedTo'] ?? '') !== '') {
            $query->where('PublishedOn', '<=', $input['publishedTo']);
        }
        $total = $query->count();
        $page = max(1, (int) ($input['page'] ?? 1));
        $size = (int) ($input['pageSize'] ?? 25);
        $size = $size < 1 ? 25 : min(500, $size);
        // Fixed whitelist: no user string reaches orderBy; '' (empty strings are not nulled) falls back to defaults.
        $column = ['title' => 'Title', 'createdAt' => 'CreatedAt'][(string) ($input['sortBy'] ?? '')] ?? 'PublishedOn';
        $query->orderBy($column, ($input['sortDirection'] ?? '') === 'asc' ? 'asc' : 'desc');
        if ($column !== 'CreatedAt') {
            $query->orderByDesc('CreatedAt');
        }
        $items = $query->offset(($page - 1) * $size)->limit($size)->get()
            ->map(fn (Announcement $announcement) => $this->row($announcement))->all();

        return Api::page($items, $total, $input);
    }

    public function updateAnnouncement(string $actorId, array $input): array
    {
        $announcement = $this->find($actorId, $input);
        $announcement->fill([
            'Title' => trim($input['title']), 'Content' => trim($input['content']),
            'PublishedOn' => $input['publishedOn'], 'ExpiresOn' => $input['expiresOn'] ?? null,
            'IsActive' => $input['isActive'] ?? false,
        ])->save();
        $row = $this->row($announcement);
        unset($row['createdAt']);

        return $row;
    }

    public function deleteAnnouncement(string $actorId, array $input): array
    {
        $this->find($actorId, $input)->delete();

        return ['announcementId' => $input['announcementId']];
    }

    private function find(string $actorId, array $input): Announcement
    {
        Api::access($actorId, $input['apartmentId']);
        return Announcement::where('ApartmentId', $input['apartmentId'])->find($input['announcementId'])
            ?? Api::fail(ErrorType::NotFound, 'announcement.not_found', 'Record not found', 'Announcement record not found.');
    }

    private function row(Announcement $announcement): array
    {
        return Api::clean([
            'id' => $announcement->Id, 'apartmentId' => $announcement->ApartmentId,
            'title' => $announcement->Title, 'content' => $announcement->Content,
            'publishedOn' => $announcement->PublishedOn, 'expiresOn' => $announcement->ExpiresOn,
            'isActive' => $announcement->IsActive, 'createdAt' => $announcement->CreatedAt->toISOString(),
        ]);
    }
}
