<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AuthContextHelper;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\FinancialReport\FinancialReportRequest;
use App\Services\FinancialReportService;
use App\Http\Resources\FinancialReportResorce;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use OpenApi\Attributes as OA;

class FinancialReportController extends Controller
{
    public function __construct(
        private FinancialReportService $financialReportService
    ) {}
        #[OA\Get(
        path: '/api/financial-reports',
        summary: 'Rekapitulasi laporan keuangan',
        description: 'Mengambil laporan keuangan user berdasarkan periode yang dipilih.',
        tags: ['Financial Reports'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'start_date',
                in: 'query',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'date', example: '2026-12-01')
            ),
            new OA\Parameter(
                name: 'end_date',
                in: 'query',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'date', example: '2026-12-08')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Laporan keuangan berhasil diambil'
            ),
            new OA\Response(
                response: 401,
                description: 'Unauthenticated',
                ref: '#/components/schemas/ErrorResponse'
            ),
            new OA\Response(
                response: 422,
                description: 'Validasi gagal',
                ref: '#/components/schemas/ValidationErrorResponse'
            ),
            new OA\Response(
                response: 500,
                description: 'Terjadi kesalahan pada server',
                ref: '#/components/schemas/ErrorResponse'
            ),
        ]
    )]
    public function index(FinancialReportRequest $request): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $validated = $request->validated();

            $report = $this->financialReportService->generateReport(
                (string) $userId,
                $validated['start_date'],
                $validated['end_date']
            );

            return ResponseHelper::success(
            new FinancialReportResource($report),
            'Laporan keuangan berhasil diambil'
        );
        } catch (\Throwable $e) {
            Log::error(
                'Error saat mengambil laporan keuangan: '.$e->getMessage(),
                ['exception' => $e]
            );

            return ResponseHelper::error(
                'Terjadi kesalahan pada server',
                500
            );

            
        }
    }
    #[OA\Get(
    path: '/api/financial-reports/export',
    summary: 'Unduh laporan keuangan Excel',
    description: 'Mengunduh rekapitulasi laporan keuangan dalam format Excel (.xlsx) berdasarkan periode yang dipilih.',
    tags: ['Financial Reports'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(
            name: 'start_date',
            in: 'query',
            required: true,
            schema: new OA\Schema(
                type: 'string',
                format: 'date',
                example: '2026-12-01'
            )
        ),
        new OA\Parameter(
            name: 'end_date',
            in: 'query',
            required: true,
            schema: new OA\Schema(
                type: 'string',
                format: 'date',
                example: '2026-12-08'
            )
        ),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'File laporan Excel berhasil diunduh',
            content: new OA\MediaType(
                mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                schema: new OA\Schema(
                    type: 'string',
                    format: 'binary'
                )
            )
        ),
        new OA\Response(
            response: 401,
            description: 'Unauthenticated',
            ref: '#/components/schemas/ErrorResponse'
        ),
        new OA\Response(
            response: 422,
            description: 'Validasi gagal',
            ref: '#/components/schemas/ValidationErrorResponse'
        ),
        new OA\Response(
            response: 500,
            description: 'Terjadi kesalahan pada server',
            ref: '#/components/schemas/ErrorResponse'
        ),
    ]
)]

    /**
 * Mengunduh laporan keuangan dalam format Excel.
 */
public function export(FinancialReportRequest $request): StreamedResponse|JsonResponse
{
    try {
        $userId = AuthContextHelper::userLogin()->id();

        if ($userId === null) {
            return ResponseHelper::error('Unauthenticated', 401);
        }

        $validated = $request->validated();

        $report = $this->financialReportService->generateReport(
            (string) $userId,
            $validated['start_date'],
            $validated['end_date']
        );

        $spreadsheet = $this->financialReportService->exportReportToExcel(
            $report
        );

        $fileName = sprintf(
            'laporan-keuangan-%s-sampai-%s.xlsx',
            $validated['start_date'],
            $validated['end_date']
        );

        return response()->streamDownload(
            function () use ($spreadsheet) {
                $writer = new Xlsx($spreadsheet);
                $writer->save('php://output');

                $spreadsheet->disconnectWorksheets();
            },
            $fileName,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        );
    } catch (\Throwable $e) {
        Log::error(
            'Error saat mengunduh laporan keuangan: '.$e->getMessage(),
            ['exception' => $e]
        );

        return ResponseHelper::error(
            'Terjadi kesalahan pada server',
            500
        );
    }
}
}
