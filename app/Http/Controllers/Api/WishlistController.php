<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Wishlist\ConfirmPurchaseWishlistRequest;
use App\Http\Requests\Wishlist\IndexWishlistRequest;
use App\Http\Requests\Wishlist\MoveWishlistToSavingsRequest;
use App\Http\Requests\Wishlist\StoreWishlistRequest;
use App\Http\Requests\Wishlist\UnarchiveWishlistRequest;
use App\Http\Resources\WishlistResource;
use App\Http\Requests\Wishlist\UpdateWishlistRequest;
use App\Services\WishlistService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class WishlistController extends Controller
{
    public function __construct(
        protected WishlistService $wishlistService
    ) {}

    #[OA\Get(
        path: '/api/wishlists',
        summary: 'Ambil daftar wishlist dan total saldo tabungan wishlist',
        description: 'Mengambil daftar wishlist (aktif, diarsipkan, atau dibeli) beserta total saldo tabungan wishlist. Mendukung pengurutan dan otomatis menyinkronkan masa tunda yang telah berakhir.',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'tab',
                in: 'query',
                required: false,
                description: 'Filter tab: active (delayed & pending_decision), archived, bought',
                schema: new OA\Schema(type: 'string', enum: ['active', 'archived', 'bought'])
            ),
            new OA\Parameter(
                name: 'sort',
                in: 'query',
                required: false,
                description: 'Pengurutan daftar wishlist',
                schema: new OA\Schema(type: 'string', enum: ['latest', 'oldest', 'price_asc', 'price_desc', 'delay_asc', 'delay_desc', 'progress_desc'])
            ),
            new OA\Parameter(
                name: 'category',
                in: 'query',
                required: false,
                description: 'Filter kategori wishlist',
                schema: new OA\Schema(type: 'string', enum: ['Barang', 'Non Barang'])
            ),
            new OA\Parameter(
                name: 'search',
                in: 'query',
                required: false,
                description: 'Cari wishlist berdasarkan nama item',
                schema: new OA\Schema(type: 'string')
            ),
            new OA\Parameter(
                name: 'filter',
                in: 'query',
                required: false,
                description: 'Filter status sesuai dropdown: delay_not_ended, delay_ended, achieved, not_achieved',
                schema: new OA\Schema(type: 'string', enum: ['delay_not_ended', 'delay_ended', 'achieved', 'not_achieved'])
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Data wishlist berhasil diambil.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
        ]
    )]
    public function index(IndexWishlistRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $tab = $validated['tab'] ?? null;
        $sort = $validated['sort'] ?? null;
        $category = $validated['category'] ?? null;
        $search = $validated['search'] ?? null;
        $filter = $validated['filter'] ?? null;

        $result = $this->wishlistService->getAll($tab, $sort, $category, $search, $filter);

        return ResponseHelper::success(
            [
                'items' => WishlistResource::collection($result['items']),
                'wishlist_wallet_id' => $result['wishlist_wallet_id'],
                'total_wishlist_savings' => $result['total_wishlist_savings'],
                'remaining_needed_for_all_wishlists' => $result['remaining_needed_for_all_wishlists'],
                'total_archived_amount' => $result['total_archived_amount'],
                'active_count' => $result['active_count'],
                'archived_count' => $result['archived_count'],
                'expired_count' => $result['expired_count'],
            ],
            'Data wishlist berhasil diambil.'
        );
    }

    #[OA\Post(
        path: '/api/wishlists',
        summary: 'Tambah wishlist baru',
        description: 'Membuat wishlist baru dengan masa tunda (default 7 hari) dan status awal delayed.',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['item_name', 'category', 'price'],
                properties: [
                    new OA\Property(property: 'item_name', type: 'string', maxLength: 200, example: 'Sepatu lari'),
                    new OA\Property(property: 'category', type: 'string', enum: ['Barang', 'Non Barang'], example: 'Barang'),
                    new OA\Property(property: 'purchase_url', type: 'string', nullable: true, example: 'tokopedia.com/headphone-nirkabel'),
                    new OA\Property(property: 'price', type: 'number', format: 'float', example: 8000000, description: 'Target Budget (wajib, atau gunakan alias target_budget)'),
                    new OA\Property(property: 'target_budget', type: 'number', format: 'float', nullable: true, example: 8000000, description: 'Alias opsional untuk Target Budget jika tidak mengirim price'),
                    new OA\Property(property: 'delay_days', type: 'integer', minimum: 7, nullable: true, example: 7, description: 'Masa tunda minimal 7 hari (default 7)'),
                    new OA\Property(property: 'notes', type: 'string', nullable: true, example: 'Tunggu gajian bulan depan'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Wishlist berhasil ditambahkan.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
            new OA\Response(response: 422, description: 'Validasi gagal.'),
        ]
    )]
    public function store(StoreWishlistRequest $request): JsonResponse
    {
        $wishlist = $this->wishlistService->create($request->validated());

        return ResponseHelper::success(
            new WishlistResource($wishlist),
            'Wishlist berhasil ditambahkan.',
            201
        );
    }

    #[OA\Get(
        path: '/api/wishlists/{id}',
        summary: 'Lihat detail wishlist',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'UUID wishlist', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Detail wishlist berhasil diambil.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
            new OA\Response(response: 404, description: 'Wishlist tidak ditemukan.'),
        ]
    )]
    public function show(string $id): JsonResponse
    {
        $wishlist = $this->wishlistService->getById($id);

        return ResponseHelper::success(
            new WishlistResource($wishlist),
            'Detail wishlist berhasil diambil.'
        );
    }
        #[OA\Put(
        path: '/api/wishlists/{id}',
        summary: 'Ubah wishlist',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(example: ['item_name' => 'Headphone', 'price' => 1500000])
        ),
        responses: [
            new OA\Response(response: 200, description: 'Wishlist berhasil diubah.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
            new OA\Response(response: 404, description: 'Wishlist tidak ditemukan.'),
            new OA\Response(response: 422, description: 'Validasi gagal.'),
        ]
    )]
    public function update(UpdateWishlistRequest $request, string $id): JsonResponse
    {
        $wishlist = $this->wishlistService->update($id, $request->validated());

        return ResponseHelper::success(new WishlistResource($wishlist), 'Wishlist berhasil diubah.');
    }

    #[OA\Delete(
        path: '/api/wishlists/{id}',
        summary: 'Hapus wishlist',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'UUID wishlist', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Wishlist berhasil dihapus.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
            new OA\Response(response: 404, description: 'Wishlist tidak ditemukan.'),
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        $this->wishlistService->delete($id);

        return ResponseHelper::success(null, 'Wishlist berhasil dihapus.');
    }

    #[OA\Post(
        path: '/api/wishlists/{id}/archive',
        summary: 'Arsipkan wishlist dan jeda hitung mundur',
        description: 'Memindahkan wishlist ke arsip dan menjeda waktu hitung mundur masa tunda.',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'UUID wishlist', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Wishlist berhasil diarsipkan.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
            new OA\Response(response: 404, description: 'Wishlist tidak ditemukan.'),
            new OA\Response(response: 422, description: 'Wishlist tidak dapat diarsipkan.'),
        ]
    )]
    public function archive(string $id): JsonResponse
    {
        $wishlist = $this->wishlistService->archive($id);

        return ResponseHelper::success(
            new WishlistResource($wishlist),
            'Wishlist berhasil diarsipkan.'
        );
    }

    #[OA\Post(
        path: '/api/wishlists/{id}/unarchive',
        summary: 'Aktifkan kembali wishlist dari arsip',
        description: 'Mengembalikan wishlist dari arsip ke daftar aktif. Jika dulu diarsipkan manual oleh pengguna, sisa waktu dilanjutkan. Jika masuk arsip karena waktu habis dan saldo kurang, waktu diulang sesuai delay_days awal (atau delay_days baru jika dikirim).',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'UUID wishlist', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'delay_days', type: 'integer', minimum: 7, nullable: true, example: null, description: 'Opsional: durasi tunda baru (7-365 hari)'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Wishlist berhasil diaktifkan kembali.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
            new OA\Response(response: 404, description: 'Wishlist tidak ditemukan.'),
            new OA\Response(response: 422, description: 'Wishlist bukan berstatus arsip atau validasi gagal.'),
        ]
    )]
    public function unarchive(UnarchiveWishlistRequest $request, string $id): JsonResponse
    {
        $delayDays = $request->validated('delay_days') !== null ? (int) $request->validated('delay_days') : null;
        $wishlist = $this->wishlistService->unarchive($id, $delayDays);

        return ResponseHelper::success(
            new WishlistResource($wishlist),
            'Wishlist berhasil diaktifkan kembali.'
        );
    }

    #[OA\Post(
        path: '/api/wishlists/{id}/move-to-savings',
        summary: 'Masukkan wishlist ke daftar Tabungan (dropdown Wishlist)',
        description: 'Menandai wishlist agar tampil di bawah dropdown Wishlist pada halaman Tabungan sambil tetap tampil di halaman Wishlist, serta menyimpan opsi notifikasi saat saldo cukup.',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'UUID wishlist', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'notify_when_sufficient', type: 'boolean', nullable: true, example: true, description: 'Aktifkan notifikasi saat saldo dompet wishlist mencukupi'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Wishlist berhasil dimasukkan ke tabungan.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
            new OA\Response(response: 404, description: 'Wishlist tidak ditemukan.'),
            new OA\Response(response: 422, description: 'Wishlist tidak dapat dimasukkan ke tabungan.'),
        ]
    )]
    public function moveToSavings(MoveWishlistToSavingsRequest $request, string $id): JsonResponse
    {
        $notifyWhenSufficient = (bool) ($request->validated('notify_when_sufficient') ?? false);
        $wishlist = $this->wishlistService->moveToSavings($id, $notifyWhenSufficient);

        return ResponseHelper::success(
            new WishlistResource($wishlist),
            'Wishlist berhasil dimasukkan ke tabungan.'
        );
    }

    #[OA\Post(
        path: '/api/wishlists/{id}/confirm-purchase',
        summary: 'Konfirmasi pembelian wishlist setelah masa tunda berakhir',
        description: 'Jika purchased=true, saldo tabungan wishlist dikurangi sesuai harga barang dan status menjadi bought. Jika purchased=false, wishlist dipindahkan ke arsip.',
        tags: ['Wishlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'UUID wishlist', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['purchased'],
                properties: [
                    new OA\Property(property: 'purchased', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Keputusan pembelian wishlist berhasil diproses.'),
            new OA\Response(response: 401, description: 'Unauthenticated.'),
            new OA\Response(response: 404, description: 'Wishlist tidak ditemukan.'),
            new OA\Response(response: 422, description: 'Wishlist belum siap dibeli atau saldo kurang.'),
        ]
    )]
    public function confirmPurchase(ConfirmPurchaseWishlistRequest $request, string $id): JsonResponse
    {
        $wishlist = $this->wishlistService->confirmPurchase($id, (bool) $request->validated('purchased'));

        return ResponseHelper::success(
            new WishlistResource($wishlist),
            $request->validated('purchased')
                ? 'Pembelian wishlist berhasil dikonfirmasi.'
                : 'Wishlist dipindahkan ke arsip.'
        );
    }
}
