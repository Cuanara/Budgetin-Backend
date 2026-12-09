<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnnualExpensesRequest;
use App\Http\Resources\AnnualExpensesResource;
use App\Http\Resources\DashboardResource;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService
    ) {}

    #[OA\Get(
        path: '/api/dashboard',
        summary: 'Ambil ringkasan data Beranda',
        description: 'Mengambil saldo saat ini (Main Wallet), pengeluaran bulan ini beserta kategori, persentase pengeluaran bulan ini, dan transaksi terbaru.',
        security: [['bearerAuth' => []]],
        tags: ['Dashboard'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Data dashboard berhasil diambil',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(property: 'message', type: 'string', example: 'Data dashboard berhasil diambil'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(
                                    property: 'current_balance',
                                    type: 'object',
                                    properties: [
                                        new OA\Property(property: 'amount', type: 'number', format: 'float', example: 1650000.0),
                                        new OA\Property(property: 'estimated_daily_expense', type: 'number', format: 'float', example: 55000.0),
                                        new OA\Property(property: 'estimated_days_remaining', type: 'integer', nullable: true, example: 15),
                                    ]
                                ),
                                new OA\Property(
                                    property: 'current_savings',
                                    type: 'object',
                                    properties: [
                                        new OA\Property(property: 'amount', type: 'number', format: 'float', example: 10650000.0),
                                        new OA\Property(property: 'total_wishlist_price', type: 'number', format: 'float', example: 20650000.0),
                                        new OA\Property(property: 'remaining_for_wishlist', type: 'number', format: 'float', example: 10000000.0),
                                    ]
                                ),
                                new OA\Property(
                                    property: 'monthly_expense',
                                    type: 'object',
                                    properties: [
                                        new OA\Property(property: 'total', type: 'number', format: 'float', example: 1250000.0),
                                        new OA\Property(property: 'percentage_of_budget', type: 'number', format: 'float', example: 25.0),
                                        new OA\Property(
                                            property: 'by_category',
                                            type: 'array',
                                            items: new OA\Items(
                                                type: 'object',
                                                properties: [
                                                    new OA\Property(property: 'category_id', type: 'string', format: 'uuid'),
                                                    new OA\Property(property: 'name', type: 'string'),
                                                    new OA\Property(property: 'color', type: 'string', nullable: true),
                                                    new OA\Property(property: 'total', type: 'number', format: 'float'),
                                                    new OA\Property(property: 'percentage', type: 'number', format: 'float'),
                                                ]
                                            )
                                        ),
                                    ]
                                ),
                                new OA\Property(
                                    property: 'expense_summary',
                                    type: 'object',
                                    properties: [
                                        new OA\Property(property: 'percentage_used', type: 'number', format: 'float'),
                                        new OA\Property(property: 'spent_amount', type: 'number', format: 'float'),
                                        new OA\Property(property: 'budget_amount', type: 'number', format: 'float'),
                                    ]
                                ),
                                new OA\Property(
                                    property: 'recent_transactions',
                                    type: 'array',
                                    items: new OA\Items(
                                        type: 'object',
                                        properties: [
                                            new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                                            new OA\Property(property: 'title', type: 'string'),
                                            new OA\Property(property: 'category_name', type: 'string'),
                                            new OA\Property(property: 'type', type: 'string'),
                                            new OA\Property(property: 'amount', type: 'number', format: 'float'),
                                            new OA\Property(property: 'transaction_date', type: 'string', format: 'date'),
                                        ]
                                    )
                                ),
                            ]
                        ),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Unauthenticated',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
            ),
            new OA\Response(
                response: 500,
                description: 'Terjadi kesalahan pada server',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
            ),
        ]
    )]
    public function index(): JsonResponse
    {
        $userId = (string) Auth::id();
        $data = $this->dashboardService->getDashboardData($userId);

        return ResponseHelper::success(
            new DashboardResource($data),
            'Data dashboard berhasil diambil'
        );
    }

    #[OA\Get(
        path: '/api/dashboard/annual-expenses',
        summary: 'Ambil grafik pengeluaran tahunan',
        description: 'Mengambil total pengeluaran setiap bulan selama satu tahun untuk pengguna yang sedang login.',
        security: [['bearerAuth' => []]],
        tags: ['Dashboard'],
        parameters: [
            new OA\Parameter(
                name: 'year',
                description: 'Tahun pengeluaran yang ingin ditampilkan',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', example: 2026)
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Grafik pengeluaran tahunan berhasil diambil',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(property: 'message', type: 'string', example: 'Grafik pengeluaran tahunan berhasil diambil'),
                        new OA\Property(property: 'data', type: 'object'),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Unauthenticated',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
            ),
            new OA\Response(
                response: 422,
                description: 'Validasi gagal',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')
            ),
            new OA\Response(
                response: 500,
                description: 'Terjadi kesalahan pada server',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
            ),
        ]
    )]
    public function annualExpenses(AnnualExpensesRequest $request): JsonResponse
    {
        $year = (int) ($request->validated('year') ?? now()->year);
        $userId = (string) Auth::id();

        $data = $this->dashboardService->getAnnualExpenses(
            $userId,
            $year
        );

        return ResponseHelper::success(
            new AnnualExpensesResource($data),
            'Grafik pengeluaran tahunan berhasil diambil'
        );
    }
}
