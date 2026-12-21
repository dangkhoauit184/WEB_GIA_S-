<?php
namespace App\Modules\Administration\Features\Staff;

final class StaffController extends \App\Shared\ApiController
{
    public function index() { return $this->respond(fn()=>\App\Shared\ApiModel::map(StaffService::all())); }
    public function create() { return $this->respond(fn()=>\App\Shared\ApiModel::map(StaffService::create($this->input())),201); }
    public function profile($id) { return $this->respond(fn()=>\App\Shared\ApiModel::map(StaffService::profile((int)$id))); }
    public function updateProfile($id) { return $this->respond(fn()=>\App\Shared\ApiModel::map(StaffService::updateProfile((int)$id,$this->input()))); }
    public function publicVisibility($id) { return $this->respond(fn()=>\App\Shared\ApiModel::map(StaffService::setPublicVisibility((int)$id,$this->input()))); }
    public function uploadAvatar($id) { return $this->respond(fn()=>\App\Shared\ApiModel::map(StaffService::uploadAvatar((int)$id,$this->request->getFile('avatar')))); }
    public function deleteAvatar($id) { return $this->respond(fn()=>\App\Shared\ApiModel::map(StaffService::deleteAvatar((int)$id))); }
    public function serveAvatar(string $hash)
    {
        $path = StaffRepository::avatarFilePath($hash);
        if ($path === null || !is_file($path)) {
            return $this->response->setStatusCode(404)->setBody('Not Found');
        }
        return $this->response
            ->setHeader('Content-Type', 'image/jpeg')
            ->setHeader('Cache-Control', 'public, max-age=86400, immutable')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody((string)file_get_contents($path));
    }
}
