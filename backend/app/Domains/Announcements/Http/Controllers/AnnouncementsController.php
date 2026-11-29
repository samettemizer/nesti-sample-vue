<?php

namespace App\Domains\Announcements\Http\Controllers;

use App\Domains\Announcements\Http\Requests\CreateAnnouncementRequest;
use App\Domains\Announcements\Http\Requests\UpdateAnnouncementRequest;
use App\Domains\Announcements\Http\Requests\AnnouncementListRequest;
use App\Domains\Announcements\Http\Requests\DeleteAnnouncementRequest;
use App\Domains\Announcements\Http\Resources\AnnouncementListResource;
use App\Domains\Announcements\Http\Resources\AnnouncementResource;
use App\Domains\Announcements\RepositoryContract\AnnouncementsRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class AnnouncementsController extends Controller
{
    public function __construct(private readonly AnnouncementsRepository $repository) {}

    /** @return JsonResponse<array{id: string, apartmentId: string, title: string, content: string, publishedOn: string, expiresOn?: string, isActive: bool, createdAt: string}, 201> */
    public function createAnnouncement(CreateAnnouncementRequest $request): JsonResponse
    {
        $result = $this->repository->createAnnouncement((string) $request->attributes->get('actorId'), $request->all());

        return (new AnnouncementResource($result))->response()->setStatusCode(201)->header('Location', '/announcements/'.$result['id']);
    }

    /** @response array{id: string, apartmentId: string, title: string, content: string, publishedOn: string, expiresOn?: string, isActive: bool} */
    public function updateAnnouncement(UpdateAnnouncementRequest $request, string $announcementId): AnnouncementResource
    {
        return new AnnouncementResource($this->repository->updateAnnouncement((string) $request->attributes->get('actorId'), array_replace($request->all(), ['announcementId' => $announcementId])));
    }

    /** @response array{items: array<int, array{id: string, apartmentId: string, title: string, content: string, publishedOn: string, expiresOn?: string, isActive: bool, createdAt: string}>, totalCount: int, page: int, pageSize: int, totalPages: int} */
    public function listAnnouncements(AnnouncementListRequest $request): AnnouncementListResource
    {
        return new AnnouncementListResource($this->repository->listAnnouncements((string) $request->attributes->get('actorId'), $request->all()));
    }

    /** @return array{announcementId: string} */
    public function deleteAnnouncement(DeleteAnnouncementRequest $request, string $announcementId): array
    {
        return $this->repository->deleteAnnouncement((string) $request->attributes->get('actorId'), array_replace($request->all(), ['announcementId' => $announcementId]));
    }
}
