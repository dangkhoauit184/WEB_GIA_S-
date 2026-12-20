<?php
namespace App\Modules\Academic\Features\Attendance;

use App\Shared\{ApiException, Input, Store};

final class SessionCommentAdvisor
{
    public const DEFAULT_MODEL = 'gemini-4-hydrogen';
    private const DEFAULT_BASE_URL = 'https://generativelanguage.googleapis.com/v1/interactions';

    private const ALLOWED_FIELDS = [
        'hocVienId',
        'chuDe',
        'noiDung',
        'trangThaiDiemDanh',
        'diemBaiTapGiay',
        'mucTiepThu',
        'thaiDo',
        'tone',
        'coBaiTapTruoc',
        'ghiChuGiaoVien',
    ];

    private const ATTENDANCE_LABELS = [
        'co_mat' => 'Có mặt đầy đủ',
        'di_tre' => 'Đi trễ',
        'vang_co_phep' => 'Vắng có phép',
        'vang_khong_phep' => 'Vắng không phép',
    ];

    private const ATTITUDE_LABELS = [
        'tot' => 'Tốt',
        'kha' => 'Khá',
        'trung_binh' => 'Trung bình',
        'can_cai_thien' => 'Cần cải thiện',
    ];

    private const TONE_LABELS = [
        'chuan' => 'Chuẩn mực, khách quan, ngắn gọn',
        'khich_le' => 'Khích lệ, tích cực, tạo động lực cho học viên',
        'chi_tiet' => 'Chi tiết, phân tích rõ điểm mạnh và bước luyện tập cụ thể',
    ];

    public static function suggestForSession(
        array $session,
        array $students,
        array $body,
        ?callable $httpClient = null
    ): array {
        $input = self::validateInput($body);

        $target = null;
        foreach ($students as $row) {
            if ((int)$row['hoc_vien_id'] === $input['hocVienId']) {
                $target = $row;
                break;
            }
        }
        if ($target === null) {
            throw new ApiException(404, 'Học viên không thuộc ca học này.');
        }

        $attendance = $input['trangThaiDiemDanh'] ?? ($target['trang_thai_diem_danh'] ?? 'co_mat');
        $absent = in_array($attendance, ['vang_co_phep', 'vang_khong_phep'], true);

        $score = $absent
            ? null
            : ($input['diemBaiTapGiay'] ?? ($target['diem_bai_tap_giay'] !== null ? (float)$target['diem_bai_tap_giay'] : null));
        $level = $absent
            ? null
            : ($input['mucTiepThu'] ?? ($target['muc_tiep_thu'] !== null ? (int)$target['muc_tiep_thu'] : null));
        $attitude = $absent
            ? null
            : ($input['thaiDo'] ?? ($target['thai_do'] ?? null));

        $topic = $input['chuDe'] ?? trim((string)($session['chu_de_bai_hoc'] ?? ''));
        $lessonContent = $input['noiDung'] ?? trim((string)($session['noi_dung_bai_hoc'] ?? ''));

        $history = self::recentHistory(
            (int)$session['lop_id'],
            (int)$target['hoc_vien_id'],
            (string)$session['ngay'],
            (int)$session['id']
        );

        $context = [
            'hocVienId' => (int)$target['hoc_vien_id'],
            'hoTen' => (string)$target['ho_ten'],
            'tenGoi' => self::friendlyStudentName((string)$target['ho_ten']),
            'monHoc' => (string)($session['ten_mon'] ?? ''),
            'capLop' => (string)($session['ten_cap_lop'] ?? ''),
            'tenLop' => (string)($session['ten_lop'] ?? ''),
            'ngay' => (string)($session['ngay'] ?? ''),
            'chuDe' => $topic,
            'noiDung' => $lessonContent,
            'trangThaiDiemDanh' => $attendance,
            'absent' => $absent,
            'diemBaiTapGiay' => $score,
            'mucTiepThu' => $level,
            'thaiDo' => $attitude,
            'tone' => $input['tone'],
            'coBaiTapTruoc' => $input['coBaiTapTruoc'],
            'ghiChuGiaoVien' => $input['ghiChuGiaoVien'],
            'history' => $history,
        ];

        return self::generateFromContext($context, $httpClient);
    }

    public static function generateFromContext(array $ctx, ?callable $httpClient = null): array
    {
        $historyMeta = self::summarizeHistory($ctx['history'] ?? [], $ctx['diemBaiTapGiay'] ?? null);
        $ctx['historyMeta'] = $historyMeta;

        $apiKey = self::resolveApiKey();
        $model = self::resolveModel();
        $source = 'smart_template';
        $usedModel = 'rule-based-v1';
        $fallbackReason = null;
        $result = null;

        if ($apiKey !== '') {
            $gemini = self::callGemini($ctx, $apiKey, $model, $httpClient);
            if ($gemini !== null) {
                $result = $gemini;
                $source = 'gemini';
                $usedModel = $model;
            } else {
                $fallbackReason = 'api_unavailable';
            }
        } else {
            $fallbackReason = 'no_api_key';
        }

        if ($result === null) {
            $result = self::buildFallback($ctx);
        }

        $absent = !empty($ctx['absent']);
        $allowHwComment = !$absent && !empty($ctx['coBaiTapTruoc']) && ($ctx['diemBaiTapGiay'] ?? null) !== null;

        $hwComment = $allowHwComment ? self::cleanString($result['nhanXetBaiTap'] ?? null, 255) : null;
        $sessionNote = self::cleanString($result['nhanXetBuoiHoc'] ?? '', 2000) ?? '';
        $improvement = self::cleanString($result['huongCaiThien'] ?? '', 2000) ?? '';

        return [
            'hocVienId' => (int)($ctx['hocVienId'] ?? 0),
            'nhanXetBuoiHoc' => $sessionNote,
            'huongCaiThien' => $improvement,
            'nhanXetBaiTap' => $hwComment,
            'source' => $source,
            'model' => $usedModel,
            'fallbackReason' => $fallbackReason,
            'contextUsed' => [
                'tenHocVien' => (string)($ctx['tenGoi'] ?? ''),
                'monHoc' => (string)($ctx['monHoc'] ?? ''),
                'diemTruoc' => $historyMeta['prevScore'],
                'chenhLechDiem' => $historyMeta['scoreDelta'],
                'soBuoiVangGanDay' => $historyMeta['recentAbsences'],
                'coGhiChuGiaoVien' => trim((string)($ctx['ghiChuGiaoVien'] ?? '')) !== '',
            ],
        ];
    }

    public static function validateInput(array $body): array
    {
        AttendanceValidator::fields($body, self::ALLOWED_FIELDS);

        $validated = Input::validate($body, [
            'hocVienId' => ['id', true],
            'trangThaiDiemDanh' => [['co_mat', 'di_tre', 'vang_co_phep', 'vang_khong_phep'], false],
            'diemBaiTapGiay' => ['number', false],
            'mucTiepThu' => ['id', false],
            'thaiDo' => [['tot', 'kha', 'trung_binh', 'can_cai_thien'], false],
            'tone' => [['chuan', 'khich_le', 'chi_tiet'], false],
        ]);

        $score = $validated['diemBaiTapGiay'] ?? null;
        if ($score !== null && ((float)$score < 0 || (float)$score > 10)) {
            throw new ApiException(400, 'Điểm bài tập phải nằm trong khoảng 0 đến 10.');
        }

        $level = $validated['mucTiepThu'] ?? null;
        if ($level !== null && ((int)$level < 1 || (int)$level > 5)) {
            throw new ApiException(400, 'Mức tiếp thu phải từ 1 đến 5.');
        }

        $coBaiTapTruoc = false;
        if (array_key_exists('coBaiTapTruoc', $body)) {
            $coBaiTapTruoc = filter_var($body['coBaiTapTruoc'], FILTER_VALIDATE_BOOLEAN);
        }

        return [
            'hocVienId' => (int)$validated['hocVienId'],
            'chuDe' => AttendanceValidator::text($body['chuDe'] ?? null, 255),
            'noiDung' => AttendanceValidator::text($body['noiDung'] ?? null, 5000),
            'trangThaiDiemDanh' => $validated['trangThaiDiemDanh'] ?? null,
            'diemBaiTapGiay' => $score !== null ? round((float)$score, 2) : null,
            'mucTiepThu' => $level !== null ? (int)$level : null,
            'thaiDo' => $validated['thaiDo'] ?? null,
            'tone' => $validated['tone'] ?? 'chuan',
            'coBaiTapTruoc' => $coBaiTapTruoc,
            'ghiChuGiaoVien' => AttendanceValidator::text($body['ghiChuGiaoVien'] ?? null, 300),
        ];
    }

    public static function extractGeminiJson(string $rawResponse): ?array
    {
        $decoded = json_decode($rawResponse, true);
        if (!is_array($decoded)) {
            return null;
        }

        $textParts = [];
        // Interactions API v1 / v1beta steps schema
        if (!empty($decoded['steps']) && is_array($decoded['steps'])) {
            foreach ($decoded['steps'] as $step) {
                if (!is_array($step) || ($step['type'] ?? '') !== 'model_output') {
                    continue;
                }
                foreach ($step['content'] ?? [] as $part) {
                    if (is_array($part) && ($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                        $textParts[] = $part['text'];
                    }
                }
            }
        }
        // Compatibility fallback if gateway returns legacy outputs array
        if (!$textParts && !empty($decoded['outputs']) && is_array($decoded['outputs'])) {
            foreach ($decoded['outputs'] as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                    $textParts[] = $part['text'];
                }
            }
        }

        $joined = trim(implode("\n", $textParts));
        if ($joined === '') {
            return null;
        }

        // Strip accidental markdown code fence if present
        if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $joined, $m)) {
            $joined = trim($m[1]);
        }

        $payload = json_decode($joined, true);
        if (!is_array($payload)) {
            return null;
        }

        $note = self::cleanString($payload['nhanXetBuoiHoc'] ?? null, 2000);
        $improve = self::cleanString($payload['huongCaiThien'] ?? null, 2000);
        if ($note === null || $improve === null) {
            return null;
        }

        return [
            'nhanXetBuoiHoc' => $note,
            'huongCaiThien' => $improve,
            'nhanXetBaiTap' => self::cleanString($payload['nhanXetBaiTap'] ?? null, 255),
        ];
    }

    public static function buildGeminiRequestPayload(array $ctx, string $model): array
    {
        $toneKey = $ctx['tone'] ?? 'chuan';
        $toneGuide = self::TONE_LABELS[$toneKey] ?? self::TONE_LABELS['chuan'];
        $attLabel = self::ATTENDANCE_LABELS[$ctx['trangThaiDiemDanh'] ?? 'co_mat'] ?? 'Có mặt';
        $attitudeLabel = isset($ctx['thaiDo']) && isset(self::ATTITUDE_LABELS[$ctx['thaiDo']])
            ? self::ATTITUDE_LABELS[$ctx['thaiDo']]
            : 'Chưa đánh giá';
        $meta = $ctx['historyMeta'] ?? ['prevScore' => null, 'scoreDelta' => null, 'recentAbsences' => 0];

        $lines = [
            'Thông tin buổi học:',
            '- Học viên: ' . ($ctx['tenGoi'] ?: 'Học viên'),
            '- Môn / Khối: ' . trim(($ctx['monHoc'] ?? '') . ' ' . ($ctx['capLop'] ?? '')),
            '- Chủ đề buổi học: ' . (($ctx['chuDe'] ?? '') !== '' ? $ctx['chuDe'] : 'Chưa ghi cụ thể'),
            '- Điểm danh: ' . $attLabel,
        ];
        if (!empty($ctx['noiDung'])) {
            $lines[] = '- Tóm tắt nội dung dạy: ' . mb_substr((string)$ctx['noiDung'], 0, 350);
        }
        if (empty($ctx['absent'])) {
            $lines[] = '- Mức tiếp thu (1–5): ' . (($ctx['mucTiepThu'] ?? null) !== null ? $ctx['mucTiepThu'] . '/5' : 'Chưa chọn');
            $lines[] = '- Thái độ học tập: ' . $attitudeLabel;
            if (($ctx['diemBaiTapGiay'] ?? null) !== null) {
                $scoreLine = '- Điểm bài tập buổi trước: ' . self::fmtScore((float)$ctx['diemBaiTapGiay']) . '/10';
                if ($meta['prevScore'] !== null && $meta['scoreDelta'] !== null) {
                    $sign = $meta['scoreDelta'] > 0 ? '+' : '';
                    $scoreLine .= sprintf(' (buổi trước %s/10, chênh lệch %s%s điểm)', self::fmtScore($meta['prevScore']), $sign, self::fmtScore($meta['scoreDelta']));
                }
                $lines[] = $scoreLine;
            }
        }
        if (($meta['recentAbsences'] ?? 0) > 0) {
            $lines[] = '- Lưu ý chuyên cần: Vắng ' . $meta['recentAbsences'] . ' buổi trong 3 buổi gần nhất.';
        }
        $teacherHint = trim((string)($ctx['ghiChuGiaoVien'] ?? ''));
        if ($teacherHint !== '') {
            $lines[] = '- Ghi chú nhanh của giáo viên (ƯU TIÊN diễn giải tự nhiên, đầy đủ ý thành câu nhận xét sư phạm chi tiết và hướng cải thiện phù hợp): ' . $teacherHint;
        }
        $lines[] = '- Phong cách mong muốn: ' . $toneGuide;

        $needHwComment = empty($ctx['absent']) && !empty($ctx['coBaiTapTruoc']) && ($ctx['diemBaiTapGiay'] ?? null) !== null;
        $lines[] = $needHwComment
            ? '- Yêu cầu: Trả về đủ 3 trường nhanXetBuoiHoc (2–3 câu), huongCaiThien (1–2 câu cụ thể), nhanXetBaiTap (1 câu ngắn ≤ 220 ký tự).'
            : '- Yêu cầu: Trả về nhanXetBuoiHoc (2–3 câu), huongCaiThien (1–2 câu cụ thể), nhanXetBaiTap đặt null.';

        return [
            'model' => $model,
            'store' => false,
            'system_instruction' => 'Bạn là trợ lý sư phạm của trung tâm gia sư EduCenter tại Việt Nam. Viết nhận xét gửi phụ huynh bằng tiếng Việt tự nhiên, tôn trọng, mang tính xây dựng, bám sát dữ liệu buổi học và tuyệt đối không bịa điểm số hoặc nội dung không có trong dữ liệu.',
            'input' => implode("\n", $lines),
            'generation_config' => [
                'temperature' => 0.45,
                'max_output_tokens' => 512,
            ],
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'nhanXetBuoiHoc' => [
                            'type' => 'string',
                            'description' => 'Nhận xét tổng quan về tình hình học tập của học viên trong buổi học (2-3 câu, tiếng Việt).',
                        ],
                        'huongCaiThien' => [
                            'type' => 'string',
                            'description' => 'Gợi ý hướng cải thiện hoặc kế hoạch ôn luyện cụ thể cho buổi tiếp theo (1-2 câu, tiếng Việt).',
                        ],
                        'nhanXetBaiTap' => [
                            'type' => ['string', 'null'],
                            'description' => 'Nhận xét ngắn về bài tập buổi trước (tối đa 220 ký tự) hoặc null nếu không chấm bài.',
                        ],
                    ],
                    'required' => ['nhanXetBuoiHoc', 'huongCaiThien'],
                ],
            ],
        ];
    }

    private static function callGemini(array $ctx, string $apiKey, string $model, ?callable $httpClient): ?array
    {
        $payload = self::buildGeminiRequestPayload($ctx, $model);
        $url = trim((string)(getenv('GEMINI_API_BASE_URL') ?: '')) ?: self::DEFAULT_BASE_URL;

        try {
            if ($httpClient !== null) {
                $response = $httpClient($url, $payload, $apiKey);
                if (!is_array($response) || (int)($response['status'] ?? 0) < 200 || (int)($response['status'] ?? 0) >= 300) {
                    return null;
                }
                return self::extractGeminiJson((string)($response['body'] ?? ''));
            }

            if (!function_exists('curl_init')) {
                return null;
            }

            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $apiKey,
                ],
                CURLOPT_POSTFIELDS => $jsonBody,
            ]);
            $raw = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if (!is_string($raw) || $status < 200 || $status >= 300) {
                return null;
            }

            return self::extractGeminiJson($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function buildFallback(array $ctx): array
    {
        $name = 'Em ' . ($ctx['tenGoi'] ?: 'học viên');
        $subject = trim((string)($ctx['monHoc'] ?? ''));
        $topic = trim((string)($ctx['chuDe'] ?? ''));
        $topicPhrase = $topic !== '' ? 'chuyên đề "' . $topic . '"' : ($subject !== '' ? 'nội dung môn ' . $subject : 'bài học hôm nay');
        $attendance = (string)($ctx['trangThaiDiemDanh'] ?? 'co_mat');
        $score = $ctx['diemBaiTapGiay'] ?? null;
        $level = $ctx['mucTiepThu'] ?? null;
        $attitude = $ctx['thaiDo'] ?? null;
        $tone = (string)($ctx['tone'] ?? 'chuan');
        $meta = $ctx['historyMeta'] ?? ['prevScore' => null, 'scoreDelta' => null, 'recentAbsences' => 0];
        $teacherHint = trim((string)($ctx['ghiChuGiaoVien'] ?? ''));
        $hintBuckets = $teacherHint !== '' ? self::parseTeacherHint($teacherHint) : null;

        if ($attendance === 'vang_co_phep') {
            $note = "{$name} nghỉ học có phép trong buổi học về {$topicPhrase}. Giáo viên đã cập nhật tài liệu buổi học để gia đình và em tiện theo dõi.";
            if (($meta['recentAbsences'] ?? 0) >= 1) {
                $note .= ' Thời gian gần đây em nghỉ nhiều buổi nên cần theo sát để không hụt kiến thức nền.';
            }
            if ($teacherHint !== '') {
                $note .= ' Ghi nhận từ giáo viên: ' . self::formatSentence($teacherHint) . '.';
            }
            $improve = $tone === 'chi_tiet'
                ? "Đề nghị {$name} xem lại tài liệu {$topicPhrase}, tự làm các ví dụ mẫu và báo Giáo vụ nếu cần xếp buổi học bù cá nhân trước buổi kế tiếp."
                : "Em nên xem lại tài liệu {$topicPhrase} ở nhà và trao đổi sớm với giáo viên nếu có phần chưa rõ.";
            if ($hintBuckets && !empty($hintBuckets['actions'])) {
                $improve .= ' Cụ thể, em nên ' . self::joinClauses($hintBuckets['actions'], 'action') . '.';
            }
            return [
                'nhanXetBuoiHoc' => $note,
                'huongCaiThien' => $improve,
                'nhanXetBaiTap' => null,
            ];
        }

        if ($attendance === 'vang_khong_phep') {
            $note = "{$name} vắng mặt không phép trong buổi học về {$topicPhrase}. Trung tâm kính báo để phụ huynh nắm thông tin chuyên cần của em.";
            if ($teacherHint !== '') {
                $note .= ' Ghi nhận từ giáo viên: ' . self::formatSentence($teacherHint) . '.';
            }
            $improve = "Gia đình vui lòng phối hợp nhắc {$name} ôn bù lại kiến thức {$topicPhrase} và thông báo trước với Giáo vụ khi có việc bận đột xuất.";
            if ($hintBuckets && !empty($hintBuckets['actions'])) {
                $improve .= ' Đồng thời nhắc em ' . self::joinClauses($hintBuckets['actions'], 'action') . '.';
            }
            return [
                'nhanXetBuoiHoc' => $note,
                'huongCaiThien' => $improve,
                'nhanXetBaiTap' => null,
            ];
        }

        $noteParts = [];
        if ($attendance === 'di_tre') {
            $noteParts[] = "{$name} đến lớp hơi muộn nhưng đã nhanh chóng bắt nhịp với {$topicPhrase}.";
        } else {
            if ($tone === 'khich_le') {
                $noteParts[] = "{$name} tham gia đầy đủ buổi học và có tinh thần cố gắng đáng khen khi học {$topicPhrase}.";
            } else {
                $noteParts[] = "{$name} tham gia đầy đủ buổi học về {$topicPhrase}.";
            }
        }

        // Comprehension & attitude observation
        if ($level !== null) {
            if ($level >= 5) {
                $noteParts[] = $tone === 'khich_le'
                    ? 'Em tiếp thu rất nhanh (5/5), nắm chắc trọng tâm và vận dụng linh hoạt ngay trên lớp.'
                    : 'Mức độ tiếp thu xuất sắc (5/5), nắm vững kiến thức trọng tâm và giải tốt các bài vận dụng.';
            } elseif ($level === 4) {
                $noteParts[] = 'Em tiếp thu tốt (4/5), hiểu rõ phương pháp và hoàn thành tốt phần luyện tập trên lớp.';
            } elseif ($level === 3) {
                $noteParts[] = 'Em nắm được các ý chính của bài (3/5), tuy nhiên cần thêm thời gian thực hành để thao tác chắc tay hơn.';
            } elseif ($level === 2) {
                $noteParts[] = 'Em còn lúng túng ở một số bước biến đổi (2/5), cần giáo viên gợi ý mới hoàn thành trọn vẹn bài tập.';
            } else {
                $noteParts[] = 'Em gặp nhiều khó khăn khi tiếp cận kiến thức mới (1/5), cần củng cố lại phần kiến thức nền tảng liên quan.';
            }
        }

        if ($attitude === 'tot') {
            $noteParts[] = 'Thái độ học tập nghiêm túc, tập trung và chủ động tương tác trong giờ.';
        } elseif ($attitude === 'kha') {
            $noteParts[] = 'Thái độ học tập khá ổn định, chú ý nghe giảng và hợp tác tốt.';
        } elseif ($attitude === 'trung_binh') {
            $noteParts[] = 'Đôi lúc còn hơi mất tập trung, cần giáo viên nhắc nhở để duy trì nhịp làm bài.';
        } elseif ($attitude === 'can_cai_thien') {
            $noteParts[] = 'Cần cải thiện tính chủ động và sự tập trung trong giờ học để đạt hiệu quả cao hơn.';
        }

        // Score + trend observation
        $hwComment = null;
        if ($score !== null) {
            $scoreStr = self::fmtScore((float)$score);
            $trendSentence = '';
            if ($meta['scoreDelta'] !== null) {
                $delta = (float)$meta['scoreDelta'];
                if ($delta >= 0.5) {
                    $trendSentence = ' (tăng ' . self::fmtScore($delta) . ' điểm so với buổi trước, tiến bộ rõ rệt)';
                } elseif ($delta <= -0.5) {
                    $trendSentence = ' (giảm ' . self::fmtScore(abs($delta)) . ' điểm so với buổi trước, cần rà soát lại lỗi sai)';
                } else {
                    $trendSentence = ' (giữ phong độ ổn định so với buổi trước)';
                }
            }

            if ($tone === 'chi_tiet' || $level === null) {
                $noteParts[] = "Bài tập về nhà đạt {$scoreStr}/10{$trendSentence}.";
            }

            if (!empty($ctx['coBaiTapTruoc'])) {
                if ($score >= 9.0) {
                    $hwComment = "Hoàn thành bài tập rất tốt ({$scoreStr}/10){$trendSentence}, trình bày rõ ràng và chính xác.";
                } elseif ($score >= 8.0) {
                    $hwComment = "Làm bài khá chắc ({$scoreStr}/10){$trendSentence}, chỉ còn vài chi tiết nhỏ cần soát kỹ hơn.";
                } elseif ($score >= 6.5) {
                    $hwComment = "Đạt mức khá ({$scoreStr}/10){$trendSentence}, đã nắm dạng cơ bản nhưng còn sai sót ở câu vận dụng.";
                } elseif ($score >= 5.0) {
                    $hwComment = "Hoàn thành mức trung bình ({$scoreStr}/10){$trendSentence}, cần luyện thêm dạng cơ bản và kiểm tra lại bước tính.";
                } else {
                    $hwComment = "Kết quả bài tập còn thấp ({$scoreStr}/10){$trendSentence}, cần làm lại các câu sai theo hướng dẫn của giáo viên.";
                }
            }
        }

        // Improvement plan
        $improveParts = [];
        if ($attendance === 'di_tre') {
            $improveParts[] = 'Sắp xếp thời gian vào lớp đúng giờ để không bỏ lỡ phần mở đầu và sửa bài tập.';
        }
        if (($score !== null && $score < 6.5) || ($level !== null && $level <= 2)) {
            $improveParts[] = $tone === 'chi_tiet'
                ? "Ôn lại lý thuyết cốt lõi của {$topicPhrase}, làm lại các câu bị sai và hoàn thành đủ bài tập cơ bản trước khi nâng độ khó."
                : "Cần ôn kỹ lại lý thuyết nền của {$topicPhrase} và làm lại các dạng bài cơ bản để nắm chắc phương pháp.";
        } elseif (($score !== null && $score >= 8.5) && ($level === null || $level >= 4)) {
            $improveParts[] = $tone === 'khich_le'
                ? "Tiếp tục phát huy phong độ tốt hiện tại và thử sức thêm các câu vận dụng nâng cao của {$topicPhrase}."
                : "Duy trì nhịp học đều đặn và tăng cường luyện thêm các dạng bài nâng cao, tối ưu tốc độ làm bài.";
        } else {
            $improveParts[] = $tone === 'chi_tiet'
                ? "Hệ thống lại công thức/ý chính của {$topicPhrase}, làm đầy đủ bài tập giao về nhà và kiểm tra kỹ bước trình bày trước khi nộp."
                : "Ôn lại trọng tâm {$topicPhrase} và hoàn thành đều đặn bài tập luyện tập trước buổi học tới.";
        }
        if ($attitude === 'trung_binh' || $attitude === 'can_cai_thien') {
            $improveParts[] = 'Rèn thêm thói quen ghi chép ngắn gọn và chủ động đặt câu hỏi ngay khi gặp vướng mắc.';
        }

        // Weave teacher's quick notes into rich, natural Vietnamese feedback
        if ($hintBuckets !== null) {
            if (!empty($hintBuckets['strengths'])) {
                $joined = self::joinClauses($hintBuckets['strengths'], 'subject');
                $noteParts[] = $tone === 'khich_le'
                    ? "Điểm rất đáng khen trong buổi là em {$joined}."
                    : "Điểm nổi bật trong buổi là em {$joined}.";
            }
            if (!empty($hintBuckets['observations'])) {
                $joined = self::joinClauses($hintBuckets['observations'], 'plain');
                $noteParts[] = "Ghi nhận cụ thể từ giáo viên: {$joined}.";
            }
            if (!empty($hintBuckets['weaknesses'])) {
                $joined = self::joinClauses($hintBuckets['weaknesses'], 'weakness');
                $noteParts[] = "Tuy nhiên, giáo viên lưu ý em vẫn còn {$joined}.";
            }
            if (!empty($hintBuckets['actions'])) {
                $joined = self::joinClauses($hintBuckets['actions'], 'action');
                array_unshift($improveParts, "Ưu tiên cho buổi tới: em nên {$joined}.");
            }
            if (!empty($hintBuckets['weaknesses'])) {
                $joined = self::joinClauses($hintBuckets['weaknesses'], 'weakness');
                $improveParts[] = "Chú ý rà soát cẩn thận từng bước để sớm khắc phục tình trạng {$joined}.";
            }
            if ($hwComment !== null && (!empty($hintBuckets['weaknesses']) || !empty($hintBuckets['strengths']))) {
                $brief = !empty($hintBuckets['weaknesses'])
                    ? 'Lưu ý ' . self::joinClauses(array_slice($hintBuckets['weaknesses'], 0, 1), 'weakness') . '.'
                    : 'Điểm tốt: ' . self::joinClauses(array_slice($hintBuckets['strengths'], 0, 1), 'subject') . '.';
                if (mb_strlen($hwComment . ' ' . $brief) <= 250) {
                    $hwComment .= ' ' . $brief;
                }
            }
        }

        return [
            'nhanXetBuoiHoc' => implode(' ', $noteParts),
            'huongCaiThien' => implode(' ', $improveParts),
            'nhanXetBaiTap' => $hwComment !== null ? self::cleanString($hwComment, 255) : null,
        ];
    }

    public static function parseTeacherHint(string $rawHint): array
    {
        $normalized = trim((string)preg_replace('/\s+/u', ' ', $rawHint));
        $chunks = preg_split('/[,;\n]+|\s+-\s+|\.\s+/u', $normalized) ?: [];
        $clauses = [];
        foreach ($chunks as $chunk) {
            $chunk = trim($chunk, " \t\n\r\0\x0B-•*.,;");
            if ($chunk === '') {
                continue;
            }
            // Split contrasting phrases like "làm nhanh đại số nhưng hay nhầm dấu trừ"
            $subParts = preg_split('/\s+(?:nhưng|tuy nhiên|nhưng mà)\s+/iu', $chunk) ?: [$chunk];
            foreach ($subParts as $sub) {
                $sub = trim($sub, " \t\n\r\0\x0B-•*.,;");
                if ($sub !== '') {
                    $clauses[] = $sub;
                }
            }
        }

        $buckets = [
            'strengths' => [],
            'weaknesses' => [],
            'actions' => [],
            'observations' => [],
        ];

        $actionPattern = '/(^|\s)(cần|nên|luyện|ôn|làm thêm|xem lại|học thuộc|rèn|bổ sung|củng cố|khắc phục|nhắc|đọc kỹ|kiểm tra lại|tập trung vào)(\s|$)/iu';
        $weaknessPattern = '/(^|\s)(nhầm|quên|sai|chậm|yếu|chưa|hổng|khó|lỗi|thiếu|mất tập trung|lơ là|cẩu thả|vội|lúng túng|tắt|run|ngại|chép|hơi|kém|hay bỏ|bỏ sót)(\s|$)/iu';
        $strengthPattern = '/(^|\s)(tốt|giỏi|khá|chắc|nhanh|hiểu|tập trung|chủ động|tiến bộ|cẩn thận|đúng|hăng hái|tích cực|làm được|làm hết|vững|nắm|chăm|sáng tạo|tự tin|nhớ bài|rõ ràng|đầy đủ|hoàn thành|xuất sắc)(\s|$)/iu';

        foreach ($clauses as $clause) {
            if (preg_match($actionPattern, $clause)) {
                $buckets['actions'][] = $clause;
            } elseif (preg_match($weaknessPattern, $clause)) {
                $buckets['weaknesses'][] = $clause;
            } elseif (preg_match($strengthPattern, $clause)) {
                $buckets['strengths'][] = $clause;
            } else {
                $buckets['observations'][] = $clause;
            }
        }

        return $buckets;
    }

    private static function joinClauses(array $items, string $mode): string
    {
        $cleaned = [];
        foreach ($items as $item) {
            $s = trim($item, " \t\n\r\0\x0B.,;");
            if ($mode === 'subject' || $mode === 'weakness' || $mode === 'action') {
                $s = (string)preg_replace('/^(em|bé|học viên|bạn ấy|con)\s+/iu', '', $s);
            }
            if ($mode === 'weakness') {
                $s = (string)preg_replace('/^(vẫn\s+còn|còn)\s+/iu', '', $s);
            }
            if ($mode === 'action') {
                $s = (string)preg_replace('/^(cần\s+phải|nên|cần|phải)\s+/iu', '', $s);
            }
            $s = self::lcFirstVi(trim($s));
            if ($s !== '') {
                $cleaned[] = $s;
            }
        }
        $count = count($cleaned);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $cleaned[0];
        }
        $last = array_pop($cleaned);
        return implode(', ', $cleaned) . ' và ' . $last;
    }

    private static function lcFirstVi(string $text): string
    {
        if ($text === '') {
            return '';
        }
        // Preserve uppercase acronyms like BTVN, IELTS, HSG
        if (preg_match('/^[A-ZĐ]{2,}/u', $text)) {
            return $text;
        }
        return mb_strtolower(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    private static function formatSentence(string $text): string
    {
        $clean = trim($text, " \t\n\r\0\x0B.");
        return self::lcFirstVi($clean);
    }

    private static function recentHistory(int $classId, int $studentId, string $beforeDate, int $excludeSessionId): array
    {
        try {
            return Store::rows(
                "SELECT b.ngay, s.trang_thai_diem_danh, s.diem_bai_tap_giay, s.muc_tiep_thu
                 FROM so_theo_doi_buoi_hoc s
                 JOIN buoi_hoc b ON b.id = s.buoi_hoc_id
                 WHERE b.lop_id = ? AND s.hoc_vien_id = ? AND b.id <> ? AND b.ngay <= ?
                 ORDER BY b.ngay DESC, b.id DESC
                 LIMIT 3",
                [$classId, $studentId, $excludeSessionId, $beforeDate]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    private static function summarizeHistory(array $history, ?float $currentScore): array
    {
        $prevScore = null;
        $recentAbsences = 0;
        foreach ($history as $row) {
            if (in_array($row['trang_thai_diem_danh'] ?? '', ['vang_co_phep', 'vang_khong_phep'], true)) {
                $recentAbsences++;
            }
            if ($prevScore === null && isset($row['diem_bai_tap_giay']) && $row['diem_bai_tap_giay'] !== null && $row['diem_bai_tap_giay'] !== '') {
                $prevScore = (float)$row['diem_bai_tap_giay'];
            }
        }
        $delta = ($currentScore !== null && $prevScore !== null)
            ? round($currentScore - $prevScore, 2)
            : null;

        return [
            'prevScore' => $prevScore,
            'scoreDelta' => $delta,
            'recentAbsences' => $recentAbsences,
        ];
    }

    private static function friendlyStudentName(string $fullName): string
    {
        $clean = trim((string)preg_replace('/\s*\[[^\]]*\]\s*/u', ' ', $fullName));
        $clean = trim((string)preg_replace('/\s+/u', ' ', $clean));
        if ($clean === '') {
            return 'học viên';
        }
        $parts = explode(' ', $clean);
        if (count($parts) >= 2) {
            return implode(' ', array_slice($parts, -2));
        }
        return $parts[0];
    }

    private static function fmtScore(float $value): string
    {
        $rounded = round($value, 2);
        return fmod($rounded, 1.0) === 0.0
            ? (string)(int)$rounded
            : rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.');
    }

    private static function resolveApiKey(): string
    {
        $key = trim((string)(getenv('GEMINI_API_KEY') ?: ''));
        if ($key === '') {
            $key = trim((string)(getenv('GOOGLE_API_KEY') ?: ''));
        }
        return $key;
    }

    private static function resolveModel(): string
    {
        $configured = trim((string)(getenv('GEMINI_MODEL') ?: ''));
        if ($configured === '' || preg_match('/^gemini-(1\.5|2\.0|2\.5)-/i', $configured)) {
            return self::DEFAULT_MODEL;
        }
        return $configured;
    }

    private static function cleanString(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $clean = trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value));
        if ($clean === '') {
            return null;
        }
        if (mb_strlen($clean) > $max) {
            $clean = rtrim(mb_substr($clean, 0, $max - 1)) . '…';
        }
        return $clean;
    }
}
