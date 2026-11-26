<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\PurchaseOrderGenerator;
use App\Services\PurchaseRequestService;
use App\Support\AuditEvent;
use App\Support\PurchaseRequestStatus;
use Database\Seeders\MenuPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPermissions;
use Tests\Concerns\MakesProcurementData;
use Tests\TestCase;

class PurchaseRequestDeleteTest extends TestCase
{
    use RefreshDatabase, GrantsPermissions, MakesProcurementData;

    protected function holder(array $global): User
    {
        $user = User::factory()->create();
        foreach ($global as $code) {
            $this->grantGlobal($user, $code);
        }

        return User::find($user->id);
    }

    protected function request_(string $status = PurchaseRequestStatus::WAITING_SUPPLIER): PurchaseRequest
    {
        $request = $this->makeAssignedRequest($this->makeBranch('BKS'), 1000000);
        $request->update(['status' => $status]);

        return $request->fresh();
    }

    public function test_the_permission_is_seeded_as_a_global_one(): void
    {
        $this->seed(MenuPermissionSeeder::class);

        $permission = Permission::with('menu')->where('code', 'purchase_request.delete')->first();

        $this->assertNotNull($permission);
        $this->assertFalse((bool) $permission->menu->is_branch_scoped);
    }

    public function test_requests_without_a_purchase_order_can_be_deleted_and_are_only_hidden(): void
    {
        $deleter = $this->holder(['purchase_request.delete']);

        foreach ([PurchaseRequestStatus::WAITING_SUPPLIER, PurchaseRequestStatus::WAITING_APPROVAL, PurchaseRequestStatus::REJECTED, PurchaseRequestStatus::CANCELLED] as $status) {
            $request = $this->request_($status);

            $this->actingAs($deleter)->delete("/purchase-requests/{$request->id}")
                ->assertRedirect(route('purchase-requests.index'))->assertSessionHas('status');

            $this->assertNull(PurchaseRequest::find($request->id), $status);
            $kept = PurchaseRequest::withTrashed()->find($request->id);
            $this->assertNotNull($kept->deleted_at);
            $this->assertSame($deleter->id, (int) $kept->deleted_by);
            $this->assertSame(1, $kept->lines()->count());
        }

        $this->assertSame(4, AuditLog::where('event', AuditEvent::PURCHASE_REQUEST_DELETED)->count());
    }

    /** An approved request with one draft order per supplier (two suppliers). */
    protected function approvedWithOrders(): PurchaseRequest
    {
        $bks = $this->makeBranch('BKS');
        $request = $this->makePurchaseRequest($bks, [
            ['sparepart_branch_id' => $this->makeSparepartBranch($bks)->id, 'qty' => 2, 'supplier_id' => $this->makeSupplier()->id, 'unit_price' => 1000],
            ['sparepart_branch_id' => $this->makeSparepartBranch($bks)->id, 'qty' => 3, 'supplier_id' => $this->makeSupplier()->id, 'unit_price' => 2000],
        ]);
        $request->update(['status' => PurchaseRequestStatus::APPROVED]);
        (new PurchaseOrderGenerator())->generateFor($request);

        return $request->fresh('purchaseOrders');
    }

    public function test_a_request_with_an_issued_or_received_order_cannot_be_deleted(): void
    {
        $deleter = $this->holder(['purchase_request.delete']);

        foreach (['issued', 'partially_received', 'completed'] as $status) {
            $request = $this->approvedWithOrders();
            $request->purchaseOrders->last()->update(['status' => $status]); // the other one is still a draft

            $this->actingAs($deleter)->delete("/purchase-requests/{$request->id}")->assertForbidden();
            $this->actingAs($deleter)->get("/purchase-requests/{$request->id}")->assertOk()->assertDontSee('Hapus Permintaan');

            try {
                app(PurchaseRequestService::class)->delete($request, $deleter);
                $this->fail("The service must refuse as well ({$status}).");
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                $this->assertNotNull(PurchaseRequest::find($request->id));
                $this->assertSame(2, $request->purchaseOrders()->count());
            }
        }
    }

    public function test_an_approved_request_whose_orders_were_never_issued_is_deleted_with_them(): void
    {
        $deleter = $this->holder(['purchase_request.delete', 'purchase_order.view', 'report.purchase_order.view']);
        $request = $this->approvedWithOrders();
        $request->purchaseOrders->last()->update(['status' => 'cancelled']); // draft + cancelled
        $numbers = $request->purchaseOrders->pluck('number')->all();
        $orderId = $request->purchaseOrders->first()->id;

        $this->actingAs($deleter)->get("/purchase-requests/{$request->id}")
            ->assertOk()->assertSee('Hapus Permintaan')->assertSee('ikut dihapus');
        $this->actingAs($deleter)->delete("/purchase-requests/{$request->id}")->assertRedirect(route('purchase-requests.index'));

        $this->assertNull(PurchaseRequest::find($request->id));
        $this->assertSame(0, \App\Models\PurchaseOrder::whereIn('number', $numbers)->count());
        $this->assertSame(2, \App\Models\PurchaseOrder::onlyTrashed()->whereIn('number', $numbers)->count());
        $log = AuditLog::where('event', AuditEvent::PURCHASE_REQUEST_DELETED)->firstOrFail();
        $this->assertEqualsCanonicalizing($numbers, $log->old_values['purchase_orders']);

        $this->flushSession();
        $this->actingAs($deleter)->get("/purchase-orders/{$orderId}")->assertNotFound();
        $pages = ['/purchase-orders', '/reports/purchase-orders?mode=rekap', '/reports/purchase-orders?mode=detail'];
        foreach ($pages as $url) {
            $response = $this->actingAs($deleter)->get($url)->assertOk();
            foreach ($numbers as $number) {
                $response->assertDontSee($number);
            }
        }
        $this->actingAs($deleter)->get('/reports/purchase-orders?mode=supplier')->assertOk()
            ->assertDontSee($request->purchaseOrders->first()->supplier->name);
    }

    public function test_a_cancelled_receipt_of_a_deleted_order_still_shows_the_order_number_without_a_link(): void
    {
        $deleter = $this->holder(['purchase_request.delete', 'purchase_order.view']);
        $request = $this->approvedWithOrders();
        $order = $request->purchaseOrders->first();
        $order->update(['status' => 'cancelled']);
        $receipt = \App\Models\GoodsReceipt::create([
            'number' => 'PB/BKS/202611/00077', 'branch_id' => $order->branch_id, 'purchase_order_id' => $order->id,
            'receipt_date' => '2026-11-26', 'status' => 'cancelled',
        ]);
        $this->grantBranch($deleter, $order->branch, 'receipt.view');
        $this->actingAs($deleter)->delete("/purchase-requests/{$request->id}")->assertRedirect();
        $this->flushSession();

        $viewer = User::find($deleter->id);
        $this->actingAs($viewer)->get("/goods-receipts/{$receipt->id}")->assertOk()
            ->assertSee($order->number)
            ->assertDontSee(route('purchase-orders.show', $order->id), false);
        $this->actingAs($viewer)->get('/goods-receipts')->assertOk()->assertSee($order->number);
    }

    public function test_an_order_issued_after_the_page_was_loaded_still_blocks_the_delete(): void
    {
        $deleter = $this->holder(['purchase_request.delete']);
        $stale = $this->approvedWithOrders();
        $stale->purchaseOrders()->first()->update(['status' => 'issued']);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(PurchaseRequestService::class)->delete($stale, $deleter);
    }

    public function test_only_holders_of_the_new_permission_may_delete(): void
    {
        $request = $this->request_();
        $gudang = $this->holder(['purchase_request.assign_supplier', 'purchase_request.view_all', 'approval_setting.manage']);

        $this->actingAs($gudang)->get("/purchase-requests/{$request->id}")->assertOk()->assertDontSee('Hapus Permintaan');
        $this->actingAs($gudang)->delete("/purchase-requests/{$request->id}")->assertForbidden();
        $this->assertNotNull(PurchaseRequest::find($request->id));
    }

    public function test_a_holder_of_only_the_delete_permission_sees_the_list_and_the_button(): void
    {
        $request = $this->request_();
        $deleter = $this->holder(['purchase_request.delete']);

        $this->actingAs($deleter)->get('/purchase-requests')->assertOk()->assertSee($request->number);
        $this->actingAs($deleter)->get("/purchase-requests/{$request->id}")->assertOk()->assertSee('Hapus Permintaan');
    }

    public function test_a_deleted_request_disappears_from_list_detail_inbox_and_report(): void
    {
        [$manager] = $this->makeStandardApprovalConfig();
        $approver = $manager->users->first();
        $bks = $this->makeBranch('BKS');
        $deleter = $this->holder(['purchase_request.delete', 'report.purchase_request.view']);

        $pending = $this->makeAssignedRequest($bks, 5000000);
        app(PurchaseRequestService::class)->submit($pending, $this->holder(['purchase_request.assign_supplier']));
        $decided = $this->makeAssignedRequest($bks, 5000000);
        app(PurchaseRequestService::class)->submit($decided, $this->holder(['purchase_request.assign_supplier']));
        app(PurchaseRequestService::class)->reject($decided->fresh(), $approver, 'Tidak perlu', 1);

        $this->actingAs($approver)->get('/approvals')->assertOk()->assertSee($pending->number);

        $this->actingAs($deleter)->delete("/purchase-requests/{$pending->id}")->assertRedirect();
        $this->actingAs($deleter)->delete("/purchase-requests/{$decided->id}")->assertRedirect();

        $this->flushSession(); // drop the "RQ/... berhasil dihapus" flash, which names the number on purpose
        $this->actingAs($deleter)->get('/purchase-requests')->assertDontSee($pending->number)->assertDontSee($decided->number);
        $this->actingAs($deleter)->get("/purchase-requests/{$pending->id}")->assertNotFound();
        $this->actingAs($approver)->get('/approvals')->assertOk()->assertDontSee($pending->number);
        $this->actingAs($approver)->get('/approvals?tab=history')->assertOk()->assertDontSee($decided->number);
        $this->assertSame(0, app(PurchaseRequestService::class)->waitingFor($approver)->count());

        foreach (['rekap', 'detail'] as $mode) {
            $this->actingAs($deleter)->get("/reports/purchase-requests?mode={$mode}")
                ->assertOk()->assertDontSee($pending->number)->assertDontSee($decided->number);
        }
    }

    public function test_the_number_of_a_deleted_request_is_not_reused(): void
    {
        $bks = $this->makeBranch('BKS');
        $requester = User::factory()->create();
        $this->grantBranch($requester, $bks, 'purchase_request.view');
        $this->grantBranch($requester, $bks, 'purchase_request.create');
        $requester = User::find($requester->id);
        $payload = ['branch_id' => $bks->id, 'request_date' => '2026-11-26', 'lines' => [['sparepart_branch_id' => $this->makeSparepartBranch($bks)->id, 'qty' => 1]]];

        $this->actingAs($requester)->post('/purchase-requests', $payload)->assertRedirect();
        $first = PurchaseRequest::firstOrFail();
        $this->actingAs($this->holder(['purchase_request.delete']))->delete("/purchase-requests/{$first->id}");
        $this->actingAs($requester)->post('/purchase-requests', $payload)->assertRedirect();

        $this->assertNotSame($first->number, PurchaseRequest::firstOrFail()->number);
    }
}
