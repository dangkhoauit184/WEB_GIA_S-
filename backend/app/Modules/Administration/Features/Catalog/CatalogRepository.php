<?php
namespace App\Modules\Administration\Features\Catalog;

use App\Shared\{ApiException,Store};

final class CatalogRepository
{
    public static function all(string $resource,array $filters=[]): array
    {
        $definition=CatalogModel::definition($resource); $table=$definition['table'];
        $sql="SELECT * FROM `$table` WHERE 1=1"; $params=[];
        if(isset($filters['isActive']) && isset($definition['fields']['isActive'])) {
            $sql.=' AND is_active=?'; $params[]=$filters['isActive'];
        }
        if(!empty($filters['q'])) {
            $columns=array_intersect_key($definition['fields'],array_flip(['ma','ten','maCoSo','tenCoSo','thanhPho']));
            $sql.=' AND ('.implode(' OR ',array_map(fn($column)=>"`$column` LIKE ?",$columns)).')';
            array_push($params,...array_fill(0,count($columns),'%'.$filters['q'].'%'));
        }
        return Store::rows($sql.' ORDER BY id',$params);
    }

    public static function find(string $resource,int $id,bool $lock=false): array
    {
        $table=CatalogModel::definition($resource)['table'];
        return Store::one("SELECT * FROM `$table` WHERE id=?".($lock?' FOR UPDATE':''),[$id])
            ?? throw new ApiException(404,'Không tìm thấy mục danh mục.','CATALOG_ITEM_NOT_FOUND');
    }

    private static function relations(string $resource,array $data): void
    {
        if($resource!=='campuses') return;
        if(isset($data['khuVucId']) && !Store::one('SELECT id FROM khu_vuc WHERE id=? AND is_active=1',[$data['khuVucId']])) {
            throw new ApiException(400,'Khu vực không tồn tại hoặc đã ngừng sử dụng.');
        }
        if(isset($data['quanLyId']) && !Store::one("SELECT u.user_id FROM users u WHERE u.user_id=? AND u.is_deleted=0
            AND (EXISTS (SELECT 1 FROM nhan_vien nv WHERE nv.user_id=u.user_id AND nv.trang_thai='dang_lam')
            OR EXISTS (SELECT 1 FROM account a JOIN role_group g ON g.group_id=a.group_id WHERE a.user_id=u.user_id
                AND a.status='active' AND a.is_deleted=0 AND g.group_name='Admin' AND g.is_deleted=0))",[$data['quanLyId']])) {
            throw new ApiException(400,'Quản lý cơ sở phải là nhân viên đang làm hoặc quản trị viên đang hoạt động.');
        }
    }

    private static function assertUnique(string $resource, array $data, int $excludeId = 0): void
    {
        if ($resource === 'courses' && !empty($data['ma'])
            && Store::one('SELECT id FROM khoa_hoc WHERE ma=? AND id<>? FOR UPDATE', [$data['ma'], $excludeId])) {
            throw new ApiException(409, 'Mã khóa học "'.$data['ma'].'" đã tồn tại. Vui lòng nhập mã khóa khác.', 'COURSE_CODE_EXISTS');
        }
        if ($resource === 'subjects' && !empty($data['ma'])
            && Store::one('SELECT id FROM mon_hoc WHERE ma=? AND id<>? FOR UPDATE', [$data['ma'], $excludeId])) {
            throw new ApiException(409, 'Mã môn học "'.$data['ma'].'" đã tồn tại. Vui lòng nhập mã môn khác.', 'SUBJECT_CODE_EXISTS');
        }
        if ($resource === 'campuses' && !empty($data['maCoSo'])
            && Store::one('SELECT id FROM co_so WHERE ma_co_so=? AND id<>? FOR UPDATE', [$data['maCoSo'], $excludeId])) {
            throw new ApiException(409, 'Mã cơ sở "'.$data['maCoSo'].'" đã tồn tại. Vui lòng nhập mã cơ sở khác.', 'CAMPUS_CODE_EXISTS');
        }
        if ($resource === 'regions' && !empty($data['ten'])) {
            $city = $data['thanhPho'] ?? null;
            if ($city === null && $excludeId > 0) {
                $city = Store::one('SELECT thanh_pho FROM khu_vuc WHERE id=?', [$excludeId])['thanh_pho'] ?? 'TP. Hồ Chí Minh';
            }
            if (Store::one('SELECT id FROM khu_vuc WHERE ten=? AND thanh_pho=? AND id<>? FOR UPDATE', [$data['ten'], $city ?: 'TP. Hồ Chí Minh', $excludeId])) {
                throw new ApiException(409, 'Khu vực "'.$data['ten'].'" đã tồn tại trong cùng thành phố.', 'REGION_EXISTS');
            }
        }
    }

    public static function create(string $resource,array $data,int $actor): array
    {
        return Store::transaction(function() use($resource,$data,$actor) {
            self::relations($resource,$data); self::assertUnique($resource,$data);
            $definition=CatalogModel::definition($resource); $values=[];
            foreach($data as $key=>$value) $values[$definition['fields'][$key]]=$value;
            $id=Store::insert($definition['table'],$values); $after=self::find($resource,$id);
            Store::recordAudit($actor,'them',$definition['table'],$id,null,$after);
            return $after;
        });
    }

    public static function update(string $resource,int $id,array $data,int $actor): array
    {
        return Store::transaction(function() use($resource,$id,$data,$actor) {
            $before=self::find($resource,$id,true); self::relations($resource,$data);
            self::assertUnique($resource,$data,$id);
            $definition=CatalogModel::definition($resource);
            Store::update($definition['table'],'id',$id,$data,$definition['fields']);
            $after=self::find($resource,$id);
            Store::recordAudit($actor,'sua',$definition['table'],$id,$before,$after);
            return $after;
        });
    }

    public static function settings(): array
    {
        $rows = Store::rows("SELECT khoa,gia_tri AS giaTri,mo_ta AS moTa,updated_at AS updatedAt FROM cau_hinh WHERE khoa NOT LIKE 'phong_hoc.%' AND khoa NOT LIKE 'payment.%' AND khoa<>'public_hidden_teacher_ids' ORDER BY khoa");
        $byKey = array_column($rows, null, 'khoa');
        $defaults = [
            'hotline_trung_tam' => ['khoa' => 'hotline_trung_tam', 'giaTri' => '', 'moTa' => 'Hotline tổng đài tư vấn hiển thị trên website công khai', 'updatedAt' => null],
            'email_trung_tam' => ['khoa' => 'email_trung_tam', 'giaTri' => '', 'moTa' => 'Email liên hệ chung hiển thị trên website công khai', 'updatedAt' => null],
        ];
        foreach ($defaults as $k => $def) {
            if (!isset($byKey[$k])) {
                $rows[] = $def;
            }
        }
        return $rows;
    }

    public static function setting(string $key,string $value,int $actor): array
    {
        return Store::transaction(function() use($key,$value,$actor) {
            $upsertDescriptions = [
                'hotline_trung_tam' => 'Hotline tổng đài tư vấn hiển thị trên website công khai',
                'email_trung_tam' => 'Email liên hệ chung hiển thị trên website công khai',
            ];
            $before=Store::one('SELECT * FROM cau_hinh WHERE khoa=? FOR UPDATE',[$key]);
            if(!$before) {
                if (!isset($upsertDescriptions[$key])) {
                    throw new ApiException(404,'Cấu hình chưa được khởi tạo.','SETTING_NOT_FOUND');
                }
                Store::execute('INSERT INTO cau_hinh(khoa,gia_tri,mo_ta) VALUES(?,?,?)',[$key,$value,$upsertDescriptions[$key]]);
            } else {
                Store::execute('UPDATE cau_hinh SET gia_tri=? WHERE khoa=?',[$value,$key]);
            }
            $after=Store::one('SELECT * FROM cau_hinh WHERE khoa=?',[$key]);
            Store::recordAudit($actor,$before?'sua':'them','cau_hinh',null,$before,$after);
            return ['khoa'=>$key,'giaTri'=>$after['gia_tri'],'moTa'=>$after['mo_ta'],'updatedAt'=>$after['updated_at']];
        });
    }
}
