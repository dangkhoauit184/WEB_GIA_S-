<?php
namespace App\Modules\Administration\Features\Catalog;

use App\Shared\{ApiException,Input};

final class CatalogValidator
{
    public static function validate(string $resource,array $body,bool $create=true): array
    {
        CatalogModel::definition($resource);
        $rules=match($resource) {
            'courses'=>['ma'=>['string',true],'ten'=>['string',true],'moTa'=>['string',false],
                'hocPhi'=>['number',true],'isActive'=>['bool',true]],
            'subjects'=>['ma'=>['string',true],'ten'=>['string',true],'isActive'=>['bool',true]],
            'regions'=>['ten'=>['string',true],'thanhPho'=>['string',true],'isActive'=>['bool',true]],
            'campuses'=>['maCoSo'=>['string',true],'tenCoSo'=>['string',true],'diaChi'=>['string',true],
                'soDienThoai'=>['string',false],'email'=>['email',false],'khuVucId'=>['id',false],
                'quanLyId'=>['id',false],'isActive'=>['bool',true]],
            'grade-levels'=>['ten'=>['string',true]],
        };
        if($resource==='grade-levels' && $create) throw new ApiException(405,'Cấp lớp dùng danh mục cố định 1–12. Chỉ cập nhật tên.','METHOD_NOT_ALLOWED');
        if(array_diff(array_keys($body),array_keys($rules)) || (!$create && !$body)) Input::fail('fields');
        if($create) {
            $body+=['isActive'=>true];
            if($resource==='regions') $body+=['thanhPho'=>'TP. Hồ Chí Minh'];
        }
        $data=Input::validate($body,$rules,$create);
        $lengths=['ma'=>$resource==='courses'?40:20,'ten'=>$resource==='courses'?150:($resource==='grade-levels'?30:100),'thanhPho'=>100,
            'maCoSo'=>20,'tenCoSo'=>150,'diaChi'=>255,'soDienThoai'=>20,'email'=>150];
        foreach($lengths as $field=>$max) if(isset($data[$field]) && mb_strlen($data[$field])>$max) Input::fail($field);
        if($resource==='courses') {
            if(isset($data['ma']) && mb_strlen($data['ma'])>40) Input::fail('ma');
            if(isset($data['ten']) && mb_strlen($data['ten'])>150) Input::fail('ten');
            if(isset($data['moTa']) && strlen($data['moTa'])>65535) Input::fail('moTa');
            if(isset($data['hocPhi']) && ($data['hocPhi']>999999999999 || floor($data['hocPhi'])!==$data['hocPhi'])) Input::fail('hocPhi');
        }
        return $data;
    }

    public static function filters(array $query): array
    {
        $data=Input::validate($query,['q'=>['string',false]],false);
        if(isset($data['q']) && mb_strlen($data['q'])>100) Input::fail('q');
        if(array_key_exists('isActive',$query)) {
            if(!in_array($query['isActive'],['0','1',0,1],true)) Input::fail('isActive');
            $data['isActive']=(int)$query['isActive'];
        }
        return $data;
    }

    public static function setting(string $key,array $body): string
    {
        // These values are fixed by the current business specification.
        $fixed=['checkin_truoc_phut'=>'-1','checkout_sau_phut'=>'-1','checkin_tre_sau_phut'=>'0'];
        if(isset($fixed[$key])) {
            if(array_keys($body)!==['giaTri'] || !in_array($body['giaTri'],[$fixed[$key],(int)$fixed[$key]],true)) Input::fail('giaTri');
            return $fixed[$key];
        }
        if ($key==='checkin_minh_chung') {
            if (array_keys($body)!==['giaTri'] || $body['giaTri']!=='khong') Input::fail('giaTri');
            return 'khong';
        }
        if ($key==='hotline_trung_tam') {
            if (array_diff(array_keys($body),['giaTri']) || !array_key_exists('giaTri',$body)) Input::fail('fields');
            $val = trim((string)($body['giaTri'] ?? ''));
            if (mb_strlen($val) > 30) throw new ApiException(400,'Số hotline không vượt quá 30 ký tự.');
            if ($val !== '' && !preg_match('/^[0-9+\s().-]{6,30}$/', $val)) {
                throw new ApiException(400,'Số hotline chỉ gồm chữ số và ký tự +, khoảng trắng, gạch nối (6–30 ký tự).');
            }
            return $val;
        }
        if ($key==='email_trung_tam') {
            if (array_diff(array_keys($body),['giaTri']) || !array_key_exists('giaTri',$body)) Input::fail('fields');
            $val = trim((string)($body['giaTri'] ?? ''));
            if (mb_strlen($val) > 150) throw new ApiException(400,'Email trung tâm không vượt quá 150 ký tự.');
            if ($val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                throw new ApiException(400,'Email trung tâm không đúng định dạng.');
            }
            return $val;
        }
        $range=match($key) {
            'han_nhap_bao_cao_gio'=>[1,8760],
            default=>throw new ApiException(404,'Không tìm thấy cấu hình được hỗ trợ.','SETTING_NOT_FOUND'),
        };
        if(array_diff(array_keys($body),['giaTri'])) Input::fail('fields');
        $data=Input::validate($body,['giaTri'=>['integer',true]]);
        if($data['giaTri']<$range[0] || $data['giaTri']>$range[1]) Input::fail('giaTri');
        return (string)$data['giaTri'];
    }
}
