<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\SoaAndBillingRequest;
use App\Http\Requests\GenerateSoaAndBillingRequest;
use App\Http\Requests\FetchSoasByIdsRequest;
use App\Http\Requests\UpdateSoaRequest;
use App\Http\Requests\BillingStatementRequest;
use App\Http\Requests\UpdateBillingStatementRequest;
use App\Http\Requests\StoreTempAttachmentsRequest;
use App\Services\SoaAndBillingService;
use App\Services\FetchSoasByIdsService;
use App\Services\MessageService;
use App\Models\StatementOfAccount;
use Illuminate\Support\Facades\Storage;

/**
 * @OA\Tag(
 *     name="SOA and Billing Management",
 *     description="API endpoints for SOA and billing management"
 * )
 * @OA\Schema(
 *     schema="soa_and_billing",
 *     title="SOA and Billing",
 *     description="Statement of account resource",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="shipping_line_id", type="integer", example=1),
 *     @OA\Property(property="dli_sa_number", type="string", example="SA-2024-001"),
 *     @OA\Property(property="booking_ids", type="array", @OA\Items(type="integer"), example={1, 2}, description="Array of booking IDs"),
 *     @OA\Property(property="work_order", type="string", example="WO-001", nullable=true),
 *     @OA\Property(property="has_billing_statement", type="boolean", example=true, description="Whether a billing statement is attached to this SOA"),
 *     @OA\Property(property="billing_statement_id", type="integer", example=5, nullable=true, description="Linked billing statement id when generated"),
 *     @OA\Property(property="billing_statement_number", type="string", example="BS-2024-001", nullable=true, description="Linked billing statement number for badge display"),
 *     @OA\Property(property="has_invoice", type="boolean", example=true, description="Whether an invoice is attached to this SOA"),
 *     @OA\Property(property="invoice_id", type="integer", example=8, nullable=true, description="Linked invoice id when generated"),
 *     @OA\Property(property="invoice_number", type="string", example="INV-0001", nullable=true, description="Linked invoice number for badge display"),
 *     @OA\Property(property="total_amount", type="number", format="float", example=15000.00),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 * @OA\Schema(
 *     schema="SoaAndBillingGenerateInput",
 *     title="Generate SOA Input",
 *     required={"shipping_line_id", "dli_sa_number", "booking_ids"},
 *     @OA\Property(property="shipping_line_id", type="integer", example=1),
 *     @OA\Property(property="dli_sa_number", type="string", example="SA-2024-001"),
 *     @OA\Property(property="booking_ids", type="array", @OA\Items(type="integer"), example={1, 2}, description="Booking IDs (array)"),
 *     @OA\Property(property="work_order", type="string", example="WO-001", nullable=true)
 * )
 * @OA\Schema(
 *     schema="FetchSoasByIdsInput",
 *     title="Fetch SOAs by IDs Input",
 *     required={"statement_of_account_ids"},
 *     @OA\Property(property="statement_of_account_ids", type="array", @OA\Items(type="integer"), example={10, 11, 12}, description="One or more statement of account IDs. Aliases: ids, soa_ids.")
 * )
 * @OA\Schema(
 *     schema="BillingStatement",
 *     title="Billing Statement Model",
 *     description="A billing statement resource",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="statement_of_account_id", type="integer", example=1, description="Related statement of account ID"),
 *     @OA\Property(property="statement_of_account", type="object", nullable=true, description="Linked SOA (id, dli_sa_number, work_order, booking_ids, shipping_line_id)"),
 *     @OA\Property(property="shipping_line_id", type="integer", example=1, nullable=true, description="From statement_of_accounts.shipping_line_id"),
 *     @OA\Property(property="booking_ids", type="array", @OA\Items(type="integer"), nullable=true, description="From statement_of_accounts.booking_ids"),
 *     @OA\Property(property="shipping_line", type="object", nullable=true, description="Shipping line from SOA when loaded"),
 *     @OA\Property(property="booking", type="object", nullable=true, description="Booking from SOA when loaded"),
 *     @OA\Property(property="prepared_by", type="string", example="John Doe", nullable=true, description="Display name of user who prepared (from users / user_meta first_name, last_name, or user_login)"),
 *     @OA\Property(property="billing_statement_no", type="string", example="BS-2024-001"),
 *     @OA\Property(property="has_invoice", type="boolean", example=true, description="Whether an invoice is attached via the linked SOA"),
 *     @OA\Property(property="invoice_id", type="integer", example=8, nullable=true, description="Linked invoice id when generated"),
 *     @OA\Property(property="invoice_number", type="string", example="INV-0001", nullable=true, description="Linked invoice number for badge display"),
 *     @OA\Property(property="payment_term", type="string", example="Net 30", nullable=true),
 *     @OA\Property(property="ci_date", type="string", format="date", example="2024-01-15", nullable=true),
 *     @OA\Property(property="due_date", type="string", format="date", example="2024-02-15", nullable=true),
 *     @OA\Property(property="bus_style", type="string", example="Business Style", nullable=true),
 *     @OA\Property(property="has_details", type="boolean", example=false),
 *     @OA\Property(property="is_paid", type="boolean", example=false),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 * @OA\Schema(
 *     schema="BillingStatementGenerateInput",
 *     title="Generate Billing Statement Input",
 *     required={"statement_of_account_id", "billing_statement_no"},
 *     @OA\Property(property="statement_of_account_id", type="integer", example=1, description="Statement of account ID"),
 *     @OA\Property(property="billing_statement_no", type="string", example="BS-2024-001"),
 *     @OA\Property(property="prepared_by", type="integer", example=1, nullable=true, description="User ID (defaults to authenticated user if not provided)"),
 *     @OA\Property(property="payment_term", type="string", example="Net 30", nullable=true),
 *     @OA\Property(property="ci_date", type="string", format="date", example="2024-01-15", nullable=true),
 *     @OA\Property(property="due_date", type="string", format="date", example="2024-02-15", nullable=true),
 *     @OA\Property(property="bus_style", type="string", example="Business Style", nullable=true),
 *     @OA\Property(property="has_details", type="boolean", example=false, nullable=true)
 * )
 */
class SoaAndBillingController extends BaseController
{
    public function __construct(
        SoaAndBillingService $soaService,
        MessageService $messageService,
        protected FetchSoasByIdsService $fetchSoasByIdsService
    ) {
        parent::__construct($soaService, $messageService);
    }

    /**
     * @OA\Get(
     *     path="/api/soa",
     *     summary="Get list of statement of accounts",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="page", in="query", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="per_page", in="query", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="shipping_line_id", in="query", description="Filter by shipping line ID", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="date_from", in="query", description="Filter SOA created from date (Y-m-d)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="date_to", in="query", description="Filter SOA created to date (Y-m-d)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="search", in="query", description="Search by DLI SA number, work order, or shipping line name", @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="List of statement of accounts", @OA\JsonContent(
     *         @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/soa_and_billing")),
     *         @OA\Property(property="meta", type="object"),
     *         @OA\Property(property="links", type="object")
     *     )),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function index()
    {
        try {
            $perPage = request()->get('per_page', 10);
            return $this->service->list($perPage, false);
        } catch (\Exception $e) {
            return $this->messageService->responseError();
        }
    }

    /**
     * @OA\Get(
     *     path="/api/soa/export",
     *     summary="Export statement of accounts as CSV",
     *     description="Download all matching SOA records as a CSV file (no pagination). Uses the same filters as the list endpoint.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="shipping_line_id", in="query", description="Filter by shipping line ID", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="date_from", in="query", description="Filter SOA created from date (Y-m-d)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="date_to", in="query", description="Filter SOA created to date (Y-m-d)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="search", in="query", description="Search by DLI SA number, work order, or shipping line name", @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="CSV file download", @OA\MediaType(mediaType="text/csv", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function exportSoa()
    {
        try {
            return $this->service->exportSoaCsv();
        } catch (\Exception $e) {
            return $this->messageService->responseError();
        }
    }

    /**
     * @OA\Post(
     *     path="/api/soa/generate",
     *     summary="Generate a new statement of account",
     *     description="Creates a Statement of Account. Booking Number (bookings.reference_number) is always included even if absent from the shipping line template: first in the PDF transaction table and last in the CSV transaction table.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/SoaAndBillingGenerateInput")),
     *     @OA\Response(response=201, description="Statement of account generated", @OA\JsonContent(ref="#/components/schemas/soa_and_billing")),
     *     @OA\Response(response=400, ref="#/components/responses/BadRequest"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function generate(SoaAndBillingRequest $request)
    {
        try {
            $data = $request->validated();
            $soa = $this->service->generate($data);
            return response($soa, 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/soa/by-ids",
     *     summary="Fetch statement of accounts by IDs with total gross",
     *     description="Accepts an array of SOA IDs and returns those SOA details plus the combined gross amount (sum of each SOA total_amount from waybills).",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/FetchSoasByIdsInput")),
     *     @OA\Response(response=200, description="SOA list with total gross", @OA\JsonContent(
     *         @OA\Property(property="success", type="boolean", example=true),
     *         @OA\Property(property="soa", type="array", @OA\Items(ref="#/components/schemas/soa_and_billing")),
     *         @OA\Property(property="total_gross", type="number", format="float", example=45000.00)
     *     )),
     *     @OA\Response(response=400, ref="#/components/responses/BadRequest"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=422, description="Validation error"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function fetchByIds(FetchSoasByIdsRequest $request)
    {
        try {
            $result = $this->fetchSoasByIdsService->fetchByIds($request->soaIds());

            return response()->json([
                'success' => true,
                'soa' => $result['soa'],
                'total_gross' => $result['total_gross'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getMessage() === 'One or more selected statements of account do not exist.' ? 404 : 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/soa/{id}",
     *     summary="Get a specific statement of account",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Statement of account retrieved", @OA\JsonContent(
     *         @OA\Property(property="data", type="object", ref="#/components/schemas/soa_and_billing")
     *     )),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function show($id)
    {
        try {
            return $this->service->show($id);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getMessage() === 'Statement of account not found.' ? 404 : 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/soa/line-items",
     *     summary="Get line items by booking ID(s) and shipping line (transaction table list, paginated)",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="shipping_line_id", in="query", required=true, description="Shipping line ID (columns come from its transaction_information_template; Booking Number is always included as the first column even if not in the shipping line template; all bookings must belong to this shipping line)", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="booking_ids", in="query", required=true, description="Booking IDs (array). E.g. booking_ids[]=1&booking_ids[]=2 or single booking_ids[]=3", @OA\Schema(type="array", @OA\Items(type="integer"))),
     *     @OA\Parameter(name="page", in="query", description="Page number", @OA\Schema(type="integer", default=1)),
     *     @OA\Parameter(name="per_page", in="query", description="Items per page", @OA\Schema(type="integer", default=10)),
     *     @OA\Response(response=200, description="Line items list. Booking Number is always the first column; remaining columns follow the shipping line template.", @OA\JsonContent(
     *         @OA\Property(property="data", type="array", @OA\Items(type="object", description="One object per row; Booking Number is always first (bookings.reference_number), then keys match the shipping line transaction_information_template (Date, Origin, Destination, Waybill, Remarks, Plate Number, Container Number, Size, Vessel, Work Order, Stack Run, Amount, 12% VAT, Total Amount)")),
     *         @OA\Property(property="columns", type="array", description="Booking Number is always the first column.", @OA\Items(type="object", @OA\Property(property="id", type="integer", nullable=true), @OA\Property(property="name", type="string"))),
     *         @OA\Property(property="meta", type="object",
     *             @OA\Property(property="current_page", type="integer"),
     *             @OA\Property(property="from", type="integer", nullable=true),
     *             @OA\Property(property="last_page", type="integer"),
     *             @OA\Property(property="links", type="array", @OA\Items(type="object", @OA\Property(property="url", type="string", nullable=true), @OA\Property(property="label", type="string"), @OA\Property(property="active", type="boolean"))),
     *             @OA\Property(property="path", type="string"),
     *             @OA\Property(property="per_page", type="integer"),
     *             @OA\Property(property="to", type="integer", nullable=true),
     *             @OA\Property(property="total", type="integer"),
     *             @OA\Property(property="all", type="integer"),
     *             @OA\Property(property="trashed", type="integer", example=0),
     *             @OA\Property(property="total_amount", type="number", format="float"),
     *             @OA\Property(property="total_vat", type="number", format="float"),
     *             @OA\Property(property="grand_total", type="number", format="float")
     *         )
     *     )),
     *     @OA\Response(response=400, description="Missing/invalid booking_ids, shipping_line_id, or bookings do not belong to shipping line"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function lineItems()
    {
        try {
            $shippingLineId = request()->input('shipping_line_id');
            if ($shippingLineId === null || $shippingLineId === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'shipping_line_id is required.',
                ], 400);
            }
            $shippingLineId = (int) $shippingLineId;

            $bookingIds = $this->normalizeLineItemsBookingIds(request());
            if (empty($bookingIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'booking_ids (array) is required. E.g. booking_ids[]=1&booking_ids[]=2',
                ], 400);
            }

            $perPage = (int) request()->get('per_page', 10);
            $perPage = max(1, min($perPage, 100));
            $result = $this->service->getLineItemsByBookingIds($bookingIds, $shippingLineId, $perPage);
            $paginator = $result['paginator'];

            $paginatorArray = $paginator->toArray();
            $meta = [
                'current_page' => $paginatorArray['current_page'],
                'from' => $paginatorArray['from'],
                'last_page' => $paginatorArray['last_page'],
                'links' => $paginatorArray['links'],
                'path' => $paginatorArray['path'],
                'per_page' => $paginatorArray['per_page'],
                'to' => $paginatorArray['to'],
                'total' => $paginatorArray['total'],
                'all' => $paginator->total(),
                'trashed' => 0,
                'total_amount' => $result['total_amount'],
                'total_vat' => $result['total_vat'],
                'grand_total' => $result['grand_total'],
            ];

            return response()->json([
                'data' => $paginator->items(),
                'columns' => $result['columns'],
                'meta' => $meta,
            ]);
        } catch (\Exception $e) {
            $msg = $e->getMessage();
            $is400 = $msg === 'At least one booking_id is required.'
                || $msg === 'Shipping line not found.'
                || str_starts_with($msg, 'One or more bookings (ID(s):');
            return response()->json([
                'success' => false,
                'message' => $msg,
            ], $is400 ? 400 : 500);
        }
    }

    /**
     * Normalize booking_ids from request to an array of IDs.
     * Accepts booking_ids[]=1&booking_ids[]=2 or booking_ids=1 (single value as array of one).
     *
     * @return array<int>
     */
    private function normalizeLineItemsBookingIds(\Illuminate\Http\Request $request): array
    {
        if (!$request->has('booking_ids')) {
            return [];
        }
        $input = $request->input('booking_ids');
        if (is_array($input)) {
            $ids = array_values(array_filter(array_map('intval', $input)));
        } elseif ($input !== null && $input !== '') {
            $ids = [(int) $input];
        } else {
            $ids = [];
        }
        return array_values(array_unique($ids));
    }

    /**
     * @OA\Put(
     *     path="/api/soa/{id}",
     *     summary="Update a statement of account",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=false, @OA\JsonContent(
     *         @OA\Property(property="shipping_line_id", type="integer", example=1),
     *         @OA\Property(property="dli_sa_number", type="string", example="SA-2024-001"),
     *         @OA\Property(property="booking_ids", type="array", @OA\Items(type="integer"), example={1, 2}, description="Booking IDs (array)"),
     *         @OA\Property(property="work_order", type="string", example="WO-001", nullable=true)
     *     )),
     *     @OA\Response(response=200, description="Statement of account updated", @OA\JsonContent(
     *         @OA\Property(property="data", type="object", ref="#/components/schemas/soa_and_billing")
     *     )),
     *     @OA\Response(response=400, ref="#/components/responses/BadRequest"),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function update(UpdateSoaRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $soa = $this->service->updateSoa($id, $data);
            return response($soa, 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getMessage() === 'Statement of account not found.' ? 404 : 400);
        }
    }

    /**
     * Soft delete a statement of account and cascade soft delete related billing statements and invoices.
     *
     * @OA\Delete(
     *     path="/api/soa/{id}",
     *     summary="Soft delete a statement of account",
     *     description="Soft deletes the SOA and related billing statements. Related invoices are soft-deleted only when this SOA is their last active link; otherwise the SOA is detached from the shared invoice. Bookings linked only to this SOA are re-opened (is_complete=false, auto_complete_at=null).",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="SOA and related billing/invoices moved to trash", @OA\JsonContent(
     *         @OA\Property(property="message", type="string", example="Resource has been moved to trash.")
     *     )),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function destroy($id)
    {
        try {
            $this->service->destroy($id);
            return response(['message' => 'Resource has been moved to trash.'], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getMessage() === 'Statement of account not found.' ? 404 : 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/soa/{id}/download",
     *     summary="Download Statement of Account PDF",
     *     description="The PDF transaction table always starts with Booking Number, then the shipping line template columns in canonical order.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="include_attachments", in="query", required=false, description="If true, append the authenticated user's uploaded attachment images as extra PDF pages (upload via POST /soa-and-billing/attachments); folder is deleted after download", @OA\Schema(type="boolean", default=false)),
     *     @OA\Response(response=200, description="PDF file download. The transaction table always starts with Booking Number.", @OA\MediaType(mediaType="application/pdf", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function download($id)
    {
        try {
            $includeAttachments = filter_var(request()->query('include_attachments'), FILTER_VALIDATE_BOOLEAN);
            $attachmentUserId = $includeAttachments ? auth()->id() : null;

            $pdfOutput = $this->service->generatePdf($id, $attachmentUserId, $includeAttachments);

            $soa = StatementOfAccount::findOrFail($id);
            $downloadName = $soa->dli_sa_number . '.pdf';

            return response($pdfOutput, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Statement of account not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/soa/{id}/download-csv",
     *     summary="Download Statement of Account CSV (document content)",
     *     description="CSV export with the same content as the SOA PDF download (header, transaction lines, totals). Booking Number is the last transaction column.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="CSV file download", @OA\MediaType(mediaType="text/csv", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function downloadCsv($id)
    {
        try {
            return $this->service->exportSoaDocumentCsv((int) $id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Statement of account not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/billing-statements",
     *     summary="Get list of billing statements",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="page", in="query", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="per_page", in="query", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", description="Search by billing statement number, payment term, bus style, or shipping line name", @OA\Schema(type="string")),
     *     @OA\Parameter(name="statement_of_account_id", in="query", description="Filter by statement of account ID", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="shipping_line_id", in="query", description="Filter by shipping line ID", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="date_from", in="query", description="Filter billing statements created from date (Y-m-d)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="date_to", in="query", description="Filter billing statements created to date (Y-m-d)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="booking_id", in="query", description="Filter by booking ID", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="is_paid", in="query", description="Filter by payment status (0=unpaid, 1=paid)", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="List of billing statements", @OA\JsonContent(
     *         @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/BillingStatement")),
     *         @OA\Property(property="meta", type="object",
     *             @OA\Property(property="all", type="integer", example=10),
     *             @OA\Property(property="trashed", type="integer", example=2)
     *         ),
     *         @OA\Property(property="links", type="object")
     *     )),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function billingStatementsIndex()
    {
        try {
            $perPage = request()->get('per_page', 10);
            return $this->service->listBillingStatements($perPage, false);
        } catch (\Exception $e) {
            return $this->messageService->responseError();
        }
    }

    /**
     * @OA\Get(
     *     path="/api/billing-statements/export",
     *     summary="Export billing statements as CSV",
     *     description="Download all matching billing statements as a CSV file (no pagination). Uses the same filters as the list endpoint.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="search", in="query", description="Search by billing statement number, payment term, bus style, or shipping line name", @OA\Schema(type="string")),
     *     @OA\Parameter(name="shipping_line_id", in="query", description="Filter by shipping line ID", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="date_from", in="query", description="Filter billing statements created from date (Y-m-d)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="date_to", in="query", description="Filter billing statements created to date (Y-m-d)", @OA\Schema(type="string", format="date")),
     *     @OA\Response(response=200, description="CSV file download", @OA\MediaType(mediaType="text/csv", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function exportBillingStatements()
    {
        try {
            return $this->service->exportBillingStatementsCsv();
        } catch (\Exception $e) {
            return $this->messageService->responseError();
        }
    }

    /**
     * @OA\Post(
     *     path="/api/billing-statements/generate",
     *     summary="Generate a new billing statement",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/BillingStatementGenerateInput")),
     *     @OA\Response(response=201, description="Billing statement generated", @OA\JsonContent(
     *         @OA\Property(property="data", type="object", ref="#/components/schemas/BillingStatement")
     *     )),
     *     @OA\Response(response=400, ref="#/components/responses/BadRequest"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function billingStatementsGenerate(BillingStatementRequest $request)
    {
        try {
            $data = $request->validated();
            $billingStatement = $this->service->generateBillingStatement($data);
            return response($billingStatement, 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/billing-statements/{id}",
     *     summary="Get a specific billing statement",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Billing statement retrieved", @OA\JsonContent(
     *         @OA\Property(property="data", type="object", ref="#/components/schemas/BillingStatement")
     *     )),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function billingStatementsShow($id)
    {
        try {
            return $this->service->showBillingStatement($id);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getMessage() === 'Billing statement not found.' ? 404 : 500);
        }
    }

    /**
     * @OA\Put(
     *     path="/api/billing-statements/{id}",
     *     summary="Update a billing statement",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=false, @OA\JsonContent(
     *         @OA\Property(property="statement_of_account_id", type="integer", example=1),
     *         @OA\Property(property="billing_statement_no", type="string", example="BS-2024-001"),
     *         @OA\Property(property="prepared_by", type="integer", nullable=true),
     *         @OA\Property(property="payment_term", type="string", nullable=true),
     *         @OA\Property(property="ci_date", type="string", format="date", nullable=true),
     *         @OA\Property(property="due_date", type="string", format="date", nullable=true),
     *         @OA\Property(property="bus_style", type="string", nullable=true),
 *         @OA\Property(property="has_details", type="boolean", nullable=true)
     *     )),
     *     @OA\Response(response=200, description="Billing statement updated", @OA\JsonContent(
     *         @OA\Property(property="data", type="object", ref="#/components/schemas/BillingStatement")
     *     )),
     *     @OA\Response(response=400, ref="#/components/responses/BadRequest"),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function billingStatementsUpdate(UpdateBillingStatementRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $billingStatement = $this->service->updateBillingStatement($id, $data);
            return response($billingStatement, 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getMessage() === 'Billing statement not found.' ? 404 : 400);
        }
    }

    /**
     * Soft delete a billing statement (does not cascade to SOA or invoices).
     *
     * @OA\Delete(
     *     path="/api/billing-statements/{id}",
     *     summary="Soft delete a billing statement",
     *     description="Soft deletes a billing statement only. Does not soft delete the related SOA or invoices.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="Billing Statement ID", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Billing statement moved to trash", @OA\JsonContent(
     *         @OA\Property(property="message", type="string", example="Resource has been moved to trash.")
     *     )),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function billingStatementsDestroy($id)
    {
        try {
            $this->service->destroyBillingStatement($id);
            return response(['message' => 'Resource has been moved to trash.'], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getMessage() === 'Billing statement not found.' ? 404 : 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/billing-statements/{id}/download",
     *     summary="Download Billing Statement PDF",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="Billing Statement ID", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="include_attachments", in="query", required=false, description="If true, append the authenticated user's uploaded attachment images as extra PDF pages; folder is deleted after download", @OA\Schema(type="boolean", default=false)),
     *     @OA\Response(response=200, description="PDF file download", @OA\MediaType(mediaType="application/pdf", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function billingStatementsDownload($id)
    {
        try {
            $includeAttachments = filter_var(request()->query('include_attachments'), FILTER_VALIDATE_BOOLEAN);
            $attachmentUserId = $includeAttachments ? auth()->id() : null;

            $pdfOutput = $this->service->generateBillingStatementPdf($id, $attachmentUserId, $includeAttachments);

            $billingStatement = \App\Models\BillingStatement::findOrFail($id);
            $downloadName = $billingStatement->billing_statement_no . '.pdf';

            return response($pdfOutput, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Billing statement not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/billing-statements/{id}/download-csv",
     *     summary="Download Billing Statement CSV (document content)",
     *     description="CSV export with the same content as the Billing Statement PDF download.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="Billing Statement ID", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="CSV file download", @OA\MediaType(mediaType="text/csv", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function billingStatementsDownloadCsv($id)
    {
        try {
            return $this->service->exportBillingStatementDocumentCsv((int) $id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Billing statement not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/soa-and-billing/generate",
     *     summary="Generate SOA and Billing Statement in one request",
     *     description="Combined endpoint: creates Statement of Account first, then Billing Statement linked to it. One request body with SOA + Billing fields. Booking Number (bookings.reference_number) is first in the generated SOA PDF transaction table and last in the CSV transaction table.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"shipping_line_id", "dli_sa_number", "billing_statement_no"},
     *         @OA\Property(property="shipping_line_id", type="integer", example=1),
     *         @OA\Property(property="dli_sa_number", type="string", example="SA-2024-001"),
     *         @OA\Property(property="booking_ids", type="array", @OA\Items(type="integer"), example={1, 2}, description="Booking IDs (array)"),
     *         @OA\Property(property="work_order", type="string", example="WO-001", nullable=true),
     *         @OA\Property(property="billing_statement_no", type="string", example="BS-2024-001"),
     *         @OA\Property(property="prepared_by", type="integer", nullable=true),
     *         @OA\Property(property="payment_term", type="string", nullable=true),
     *         @OA\Property(property="ci_date", type="string", format="date", nullable=true),
     *         @OA\Property(property="due_date", type="string", format="date", nullable=true),
     *         @OA\Property(property="bus_style", type="string", nullable=true),
 *         @OA\Property(property="has_details", type="boolean", nullable=true)
     *     )),
     *     @OA\Response(response=201, description="SOA and Billing created", @OA\JsonContent(
     *         @OA\Property(property="data", type="object",
     *             @OA\Property(property="soa", ref="#/components/schemas/soa_and_billing"),
     *             @OA\Property(property="billing", ref="#/components/schemas/BillingStatement")
     *         )
     *     )),
     *     @OA\Response(response=400, ref="#/components/responses/BadRequest"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function generateSoaAndBilling(GenerateSoaAndBillingRequest $request)
    {
        try {
            $data = $request->validated();
            $result = $this->service->generateSoaAndBilling($data);
            return response()->json([
                'data' => [
                    'soa' => $result['soa'],
                    'billing' => $result['billing'],
                ],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/soa/{id}/download-billing-and-soa",
     *     summary="Download Billing + SOA combined (2-page PDF)",
     *     description="Hierarchy: SOA is top-level; this endpoint uses SOA ID. Returns a single PDF: Page 1 = Billing Statement, Page 2 = Statement of Account. The SOA transaction table always starts with Booking Number. Uses the billing statement linked to this SOA (first by id if multiple). Use include_attachments=true to append the user's uploaded images as extra pages.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="include_attachments", in="query", required=false, description="If true, append the authenticated user's uploaded attachment images as extra PDF pages; folder is deleted after download", @OA\Schema(type="boolean", default=false)),
     *     @OA\Response(response=200, description="PDF file download (2 pages: Billing then SOA)", @OA\MediaType(mediaType="application/pdf", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function downloadBillingAndSoa($id)
    {
        try {
            $soa = StatementOfAccount::findOrFail($id);
            $billingStatement = \App\Models\BillingStatement::where('statement_of_account_id', $soa->id)->orderBy('id')->first();
            if (!$billingStatement) {
                return response()->json([
                    'success' => false,
                    'message' => 'No billing statement found for this statement of account.',
                ], 404);
            }

            $includeAttachments = filter_var(request()->query('include_attachments'), FILTER_VALIDATE_BOOLEAN);
            $attachmentUserId = $includeAttachments ? auth()->id() : null;

            $pdfOutput = $this->service->generateBillingAndSoaCombinedPdf($billingStatement->id, $attachmentUserId, $includeAttachments);

            $downloadName = ($billingStatement->billing_statement_no ?? 'billing') . '_' . ($soa->dli_sa_number ?? 'soa') . '.pdf';

            return response($pdfOutput, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Statement of account not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/soa/{id}/download-billing-and-soa-csv",
     *     summary="Download Billing + SOA combined CSV (document content)",
     *     description="CSV export with the same content as the combined Billing + SOA PDF: billing section then SOA section. Booking Number is the last SOA transaction column. Uses SOA ID.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="CSV file download", @OA\MediaType(mediaType="text/csv", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function downloadBillingAndSoaCsv($id)
    {
        try {
            return $this->service->exportBillingAndSoaDocumentCsvBySoaId((int) $id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Statement of account not found.',
            ], 404);
        } catch (\Exception $e) {
            $status = str_contains($e->getMessage(), 'No billing statement found') ? 404 : 500;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $status);
        }
    }

    /**
     * Upload temp images for SOA/Billing PDF attachments. Use include_attachments=true on download to include them.
     *
     * @OA\Post(
     *     path="/api/soa-and-billing/attachments",
     *     summary="Upload temp attachment images",
     *     description="Upload one or more images to be optionally included as extra pages in SOA/Billing PDF downloads. One folder per user; each new upload replaces the previous. Use include_attachments=true on download to include them; folder is deleted after that download.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\RequestBody(required=true, @OA\MediaType(mediaType="multipart/form-data", @OA\Schema(
     *         required={"images[]"},
     *         @OA\Property(property="images[]", type="array", @OA\Items(type="string", format="binary"), description="Image files (jpeg, png, jpg, gif, webp; max 5MB each; max 10 files). Use field name 'images[]' so multiple files are received as an array.")
     *     ))),
     *     @OA\Response(response=200, description="Upload result", @OA\JsonContent(
     *         @OA\Property(property="expires_at", type="string", format="date-time"),
     *         @OA\Property(property="count", type="integer", example=2)
     *     )),
     *     @OA\Response(response=422, description="Validation error"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function storeAttachments(StoreTempAttachmentsRequest $request)
    {
        try {
            $userId = auth()->id();
            $files = $request->file('images');
            $files = is_array($files) ? $files : ($files ? [$files] : []);
            $count = $this->service->storeTempAttachmentsForUser($userId, $files);

            $expiresAt = now()->addHours(2)->toIso8601String();

            return response()->json([
                'expires_at' => $expiresAt,
                'count' => $count,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/soa/{id}/send-email",
     *     summary="Send SOA PDF via email",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="include_attachments", in="query", required=false, description="If true, append the authenticated user's uploaded attachment images as extra PDF pages", @OA\Schema(type="boolean", default=false)),
     *     @OA\RequestBody(required=false, @OA\JsonContent(
     *         @OA\Property(property="email", type="string", format="email", nullable=true, description="Custom recipient email (overrides shipping line email)"),
     *         @OA\Property(property="cc", type="array", @OA\Items(type="string", format="email"), nullable=true, description="CC recipients"),
     *         @OA\Property(property="subject", type="string", nullable=true, description="Custom email subject (optional; if empty, standard subject is used)"),
     *         @OA\Property(property="body", type="string", nullable=true, description="Custom email body HTML (optional; if empty, standard body is used)")
     *     )),
     *     @OA\Response(response=200, description="Email sent successfully", @OA\JsonContent(
     *         @OA\Property(property="success", type="boolean", example=true),
     *         @OA\Property(property="message", type="string", example="SOA email sent successfully")
     *     )),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function sendSoaEmail($id)
    {
        try {
            $includeAttachments = filter_var(request()->query('include_attachments'), FILTER_VALIDATE_BOOLEAN);
            $attachmentUserId = $includeAttachments ? auth()->id() : null;
            $customEmail = request()->input('email');
            $cc = request()->input('cc', []);
            $subject = request()->input('subject');
            $body = request()->input('body');

            $this->service->sendSoaEmail($id, $attachmentUserId, $includeAttachments, $customEmail, $cc, $subject, $body);

            return response()->json([
                'success' => true,
                'message' => 'SOA email sent successfully',
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Statement of account not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/billing-statements/{id}/send-email",
     *     summary="Send Billing Statement PDF via email",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="Billing Statement ID", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="include_attachments", in="query", required=false, description="If true, append the authenticated user's uploaded attachment images as extra PDF pages", @OA\Schema(type="boolean", default=false)),
     *     @OA\RequestBody(required=false, @OA\JsonContent(
     *         @OA\Property(property="email", type="string", format="email", nullable=true, description="Custom recipient email (overrides shipping line email)"),
     *         @OA\Property(property="cc", type="array", @OA\Items(type="string", format="email"), nullable=true, description="CC recipients"),
     *         @OA\Property(property="subject", type="string", nullable=true, description="Custom email subject (optional; if empty, standard subject is used)"),
     *         @OA\Property(property="body", type="string", nullable=true, description="Custom email body HTML (optional; if empty, standard body is used)")
     *     )),
     *     @OA\Response(response=200, description="Email sent successfully", @OA\JsonContent(
     *         @OA\Property(property="success", type="boolean", example=true),
     *         @OA\Property(property="message", type="string", example="Billing Statement email sent successfully")
     *     )),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function sendBillingStatementEmail($id)
    {
        try {
            $includeAttachments = filter_var(request()->query('include_attachments'), FILTER_VALIDATE_BOOLEAN);
            $attachmentUserId = $includeAttachments ? auth()->id() : null;
            $customEmail = request()->input('email');
            $cc = request()->input('cc', []);
            $subject = request()->input('subject');
            $body = request()->input('body');

            $this->service->sendBillingStatementEmail($id, $attachmentUserId, $includeAttachments, $customEmail, $cc, $subject, $body);

            return response()->json([
                'success' => true,
                'message' => 'Billing Statement email sent successfully',
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Billing statement not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/soa/{id}/send-billing-and-soa-email",
     *     summary="Send Combined Billing Statement + SOA PDF via email",
     *     description="Hierarchy: SOA is top-level; this endpoint uses SOA ID. Sends the combined PDF (Billing then SOA) for the billing statement linked to this SOA.",
     *     tags={"SOA and Billing Management"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="SOA ID (Statement of Account ID)", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="include_attachments", in="query", required=false, description="If true, append the authenticated user's uploaded attachment images as extra PDF pages", @OA\Schema(type="boolean", default=false)),
     *     @OA\RequestBody(required=false, @OA\JsonContent(
     *         @OA\Property(property="email", type="string", format="email", nullable=true, description="Custom recipient email (overrides shipping line email)"),
     *         @OA\Property(property="cc", type="array", @OA\Items(type="string", format="email"), nullable=true, description="CC recipients"),
     *         @OA\Property(property="subject", type="string", nullable=true, description="Custom email subject (optional; if empty, standard subject is used)"),
     *         @OA\Property(property="body", type="string", nullable=true, description="Custom email body HTML (optional; if empty, standard body is used)")
     *     )),
     *     @OA\Response(response=200, description="Email sent successfully", @OA\JsonContent(
     *         @OA\Property(property="success", type="boolean", example=true),
     *         @OA\Property(property="message", type="string", example="Combined Billing Statement & SOA email sent successfully")
     *     )),
     *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
     *     @OA\Response(response=500, ref="#/components/responses/GeneralError")
     * )
     */
    public function sendBillingAndSoaEmail($id)
    {
        try {
            $soa = StatementOfAccount::findOrFail($id);
            $billingStatement = \App\Models\BillingStatement::where('statement_of_account_id', $soa->id)->orderBy('id')->first();
            if (!$billingStatement) {
                return response()->json([
                    'success' => false,
                    'message' => 'No billing statement found for this statement of account.',
                ], 404);
            }

            $includeAttachments = filter_var(request()->query('include_attachments'), FILTER_VALIDATE_BOOLEAN);
            $attachmentUserId = $includeAttachments ? auth()->id() : null;
            $customEmail = request()->input('email');
            $cc = request()->input('cc', []);
            $subject = request()->input('subject');
            $body = request()->input('body');

            $this->service->sendBillingAndSoaEmail($billingStatement->id, $attachmentUserId, $includeAttachments, $customEmail, $cc, $subject, $body);

            return response()->json([
                'success' => true,
                'message' => 'Combined Billing Statement & SOA email sent successfully',
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Statement of account not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
