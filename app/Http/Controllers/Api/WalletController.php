<?php

namespace App\Http\Controllers\Api;


use App\Helpers\AuthContextHelper;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\WalletResource;
use App\http\Requests\Wallet\StoreWalletRequest;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

class WalletController extends Controller
{
    public function __construct(
        private WalletService $walletService
    ) {}
      #[OA\Get(
        path: '/api/wallets',
        summary: 'Daftar wallet pengguna',
        tags: ['Wallets'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Daftar wallet berhasil diambil'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 500, description: 'Terjadi kesalahan pada server'),
        ]
    )]
    public function index(): JsonResponse
    {
        try {
            $userId = AuthContextHelper::userLogin()->id();

            if ($userId === null) {
                return ResponseHelper::error('Unauthenticated', 401);
            }

            $wallets = $this->walletService->getWallets((string) $userId);

            return ResponseHelper::success(
                WalletResource::collection($wallets),
                'Daftar wallet berhasil diambil.'
            );
        } catch (\Throwable $e) {
            Log::error('Error saat mengambil wallet: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return ResponseHelper::error('Terjadi kesalahan pada server', 500);
        }
    }

    #[OA\Post(
    path: '/api/wallets',
    summary: 'Tambah wallet pengguna',
    description: 'Membuat wallet baru untuk pengguna yang sedang login dengan saldo awal 0.',
    tags: ['Wallets'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['name'],
            properties: [
                new OA\Property(
                    property: 'name',
                    type: 'string',
                    maxLength: 100,
                    example: 'Tabungan'
                ),
            ]
        )
    ),
    responses: [
        new OA\Response(
            response: 201,
            description: 'Wallet berhasil ditambahkan'
        ),
        new OA\Response(
            response: 401,
            description: 'Unauthenticated'
        ),
        new OA\Response(
            response: 422,
            description: 'Validasi gagal'
        ),
        new OA\Response(
            response: 500,
            description: 'Terjadi kesalahan pada server'
        ),
    ]
)]
    public function store(StoreWalletRequest $request): JsonResponse
{
    try {
        $userId = AuthContextHelper::userLogin()->id();

        if ($userId === null) {
            return ResponseHelper::error('Unauthenticated', 401);
        }

        $wallet = $this->walletService->createWallet(
            (string) $userId,
            $request->validated()
        );

        return ResponseHelper::success(
            new WalletResource($wallet),
            'Wallet berhasil ditambahkan.',
            201
        );
    } catch (\Throwable $e) {
        Log::error('Error saat menambahkan wallet: '.$e->getMessage(), [
            'exception' => $e,
        ]);

        return ResponseHelper::error('Terjadi kesalahan pada server', 500);
    }
}
}