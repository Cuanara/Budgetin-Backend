<?php

namespace App\Http\Controllers\Api;


use App\Helpers\AuthContextHelper;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\WalletResource;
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
}
