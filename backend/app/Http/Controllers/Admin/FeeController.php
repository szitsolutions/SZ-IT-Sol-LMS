<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FeeRecord;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $fees = FeeRecord::query()
            ->with(['student', 'batch.course', 'payments'])
            ->when($request->student_id, fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->when($request->batch_id, fn ($query, $batchId) => $query->where('batch_id', $batchId))
            ->when($request->status, fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $fees]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:users,id'],
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'assigned_amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $existing = FeeRecord::where('student_id', $data['student_id'])
            ->where('batch_id', $data['batch_id'])
            ->first();
        $paidAmount = (float) ($existing?->paid_amount ?? 0);
        $status = (float) $data['assigned_amount'] <= 0
            ? 'paid'
            : ($paidAmount >= (float) $data['assigned_amount'] ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid'));

        $fee = FeeRecord::updateOrCreate(
            ['student_id' => $data['student_id'], 'batch_id' => $data['batch_id']],
            [
                'assigned_amount' => $data['assigned_amount'],
                'notes' => $data['notes'] ?? null,
                'status' => $status,
            ],
        );

        return response()->json(['data' => $fee->load(['student', 'batch', 'payments'])], 201);
    }

    public function show(Request $request, FeeRecord $fee): JsonResponse
    {
        return response()->json(['data' => $fee->load(['student', 'batch.course', 'payments.recorder'])]);
    }

    public function update(Request $request, FeeRecord $fee): JsonResponse
    {
        $data = $request->validate([
            'assigned_amount' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['unpaid', 'partial', 'paid', 'waived'])],
        ]);
        $fee->update($data);
        $fee->refresh();
        $fee->recalculateStatus();

        return response()->json(['data' => $fee->fresh(['student', 'batch', 'payments'])]);
    }

    public function destroy(Request $request, FeeRecord $fee): JsonResponse
    {
        $fee->update(['status' => 'waived']);

        return response()->json(['message' => 'Fee record waived.']);
    }

    public function addPayment(Request $request, FeeRecord $fee): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'paid_at' => ['required', 'date'],
            'receipt_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($request, $fee, $data) {
            Payment::create([
                'fee_record_id' => $fee->id,
                'recorded_by' => $request->user()->id,
                ...$data,
            ]);
            $fee->paid_amount = (float) $fee->paid_amount + (float) $data['amount'];
            $fee->save();
            $fee->recalculateStatus();
        });

        return response()->json(['data' => $fee->fresh(['student', 'batch', 'payments'])], 201);
    }
}
