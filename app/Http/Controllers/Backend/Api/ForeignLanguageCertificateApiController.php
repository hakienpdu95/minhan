<?php

namespace App\Http\Controllers\Backend\Api;

use App\Http\Controllers\Controller;
use App\Models\ForeignLanguageCertificate;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class ForeignLanguageCertificateApiController extends Controller
{
    /**
     * foreign_language_certificates không có parent_id — phân cấp được nhóm
     * theo cột 'language' (Tiếng Anh, Tiếng Pháp...), mỗi ngôn ngữ là 1 nút
     * gốc tổng hợp (không phải bản ghi DB thật) chứa các chứng chỉ con.
     */
    public function index(): JsonResponse
    {
        $certificates = ForeignLanguageCertificate::query()
            ->orderBy('language')
            ->orderBy('certificate_name')
            ->get();

        $tree = $certificates
            ->groupBy('language')
            ->map(function ($group, string $language) {
                return [
                    'id'        => 'lang:' . Str::slug($language),
                    'code'      => '',
                    'name'      => $language,
                    'level'     => 1,
                    'is_active' => $group->contains('is_active', true),
                    '_children' => $group->map(fn (ForeignLanguageCertificate $c) => [
                        'id'                   => $c->id,
                        'code'                 => $c->code,
                        'name'                 => $c->certificate_name,
                        'level'                => 2,
                        'minimum_requirement'  => $c->minimum_requirement,
                        'issuing_authority'    => $c->issuing_authority,
                        'is_active'            => (bool) $c->is_active,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        return response()->json(['data' => $tree]);
    }
}
