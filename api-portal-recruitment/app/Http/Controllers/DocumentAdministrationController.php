<?php

namespace App\Http\Controllers;

use App\Enums\CandidateAction;
use App\Support\CandidatePool;
use App\Support\CandidateFiles;
use App\Enums\DocumentAdministrationStatus;
use App\Enums\DocumentStatus;
use App\Enums\RecruitmentStep;
use App\Http\Requests\DocumentReviewRequest;
use App\Http\Requests\DocumentUploadRequest;
use App\Http\Requests\FailDocumentAdministrationRequest;
use App\Models\TrnCandidateModel;
use App\Models\TrnDocumentAdministrationItemModel;
use App\Models\TrnDocumentAdministrationModel;
use App\Support\CandidateHistory;
use App\Support\DocumentData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Document administration for HR (trn_document_administration and its items). HR no longer picks the documents: they open
 * from the candidate's Administration Form template once the step is open (TrnCandidateModel::openDocumentAdministration).
 * The candidate uploads through Portal 2 (PortalDocumentAdministrationController) and any HR user reviews. The request passes
 * by itself once every required document is approved, and fails only through fail().
 */
class DocumentAdministrationController extends BaseController
{
	/**
	 * GET /candidates/{kode}/document-administrations — every request with its documents, newest first. Opens the documents from
	 * the Administration Form template first when the step is open and there are none yet.
	 */
	public function index(Request $request, TrnCandidateModel $candidate)
	{
		$candidate->openDocumentAdministration($this->nik($request));

		return $this->jsonTrue([
			'data' => $candidate->documentAdministrations()->with('items.dokumen')->orderByDesc('id')->get(),
		]);
	}

	/** GET /document-administrations/{id} */
	public function show(TrnDocumentAdministrationModel $documentAdministration)
	{
		return $this->jsonTrue(['data' => $documentAdministration->load('items.dokumen', 'candidate')]);
	}

	/** POST /document-administrations/{id}/fail {alasan} — HR fails the step, which fails the candidate. */
	public function fail(FailDocumentAdministrationRequest $request, TrnDocumentAdministrationModel $documentAdministration)
	{
		if ($reason = $this->cannotChange($documentAdministration)) return $this->jsonFalse($reason, 409);

		$nik = $this->nik($request);
		$pool = $request->validated('pool');
		DB::transaction(function () use ($documentAdministration, $request, $nik, $pool) {
			$documentAdministration->close(DocumentAdministrationStatus::Failed, $nik, ['alasan_gagal' => $request->validated('alasan')]);
			// the reason here is free text: it becomes the pool row's notes (no reason code)
			CandidatePool::fromChoice($pool, $documentAdministration->candidate, null, $request->validated('alasan'), $nik, $request->validated('kode_alasan_pool'), $request->validated('catatan_pool'));
		});

		return $this->jsonTrue(['data' => $this->fresh($documentAdministration), 'message' => 'Document administration failed.' . CandidatePool::message($pool)]);
	}

	/**
	 * POST /document-administrations/{id}/documents/{item}/upload (multipart) {file, approve?} — HR uploads for the
	 * candidate. Approved at once unless approve = false. An approved document must be rejected before a new upload.
	 */
	public function upload(DocumentUploadRequest $request, TrnDocumentAdministrationModel $documentAdministration, int $item)
	{
		$document = $this->item($documentAdministration, $item);
		if ($reason = $this->cannotChange($documentAdministration)) return $this->jsonFalse($reason, 409);
		if (!$document->status->acceptsUpload()) {
			return $this->jsonFalse('An approved document cannot be replaced. Reject it first.', 409);
		}

		// HR may type the document's data too; without it the HRIS draft falls back to the candidate's profile
		$data = null;
		$raw = DocumentData::fromRequest($request->input('data'));
		if ($raw !== null) {
			[$data, $errors] = DocumentData::validate($document->kode_dokumen, $raw, $documentAdministration->candidate);
			if ($errors) return $this->jsonFalse(['message' => 'Please check the data of this document.', 'data' => $errors], 400);
		}

		$nik = $this->nik($request);
		$approve = $request->boolean('approve', true);
		$now = now(resolve('app_timezone'));

		$document->replaceFile($request->file('file'), function (array $file) use ($documentAdministration, $document, $approve, $nik, $now, $data) {
			$document->update([
				...$file,
				'data' => $data,
				'status' => $approve ? DocumentStatus::Approved : DocumentStatus::Uploaded,
				'uploaded_by' => $nik,
				'alasan_ditolak' => null,
				'reviewed_at' => $approve ? $now : null,
				'reviewed_by' => $approve ? $nik : null,
				'updated_by' => $nik,
			]);
			$name = $document->dokumen?->nama ?? "Document #{$document->id}";
			CandidateHistory::log($documentAdministration->candidate, CandidateAction::DocumentUploaded, RecruitmentStep::DocumentAdministration, ['reference' => $documentAdministration->id, 'note' => "$name, uploaded by HR"]);
			if ($approve) {
				CandidateHistory::log($documentAdministration->candidate, CandidateAction::DocumentApproved, RecruitmentStep::DocumentAdministration, ['reference' => $documentAdministration->id, 'note' => $name]);
				$documentAdministration->passIfComplete($nik);
			}
		});

		return $this->jsonTrue([
			'data' => $this->fresh($documentAdministration),
			'message' => $approve ? 'Document uploaded and approved.' : 'Document uploaded.',
		]);
	}

	/** POST /document-administrations/{id}/documents/{item}/approve {uploaded_at} — only an uploaded document. */
	public function approve(DocumentReviewRequest $request, TrnDocumentAdministrationModel $documentAdministration, int $item)
	{
		$document = $this->item($documentAdministration, $item);
		if ($reason = $this->cannotChange($documentAdministration)) return $this->jsonFalse($reason, 409);
		if ($document->status !== DocumentStatus::Uploaded) {
			return $this->jsonFalse("A document that is {$document->status->value} cannot be approved.", 409);
		}
		if ($reason = $this->staleReview($document, $request)) return $this->jsonFalse($reason, 409);

		$nik = $this->nik($request);
		DB::transaction(function () use ($documentAdministration, $document, $nik) {
			$document->update($this->review(DocumentStatus::Approved, $nik));
			CandidateHistory::log($documentAdministration->candidate, CandidateAction::DocumentApproved, RecruitmentStep::DocumentAdministration, [
				'reference' => $documentAdministration->id, 'note' => $document->dokumen?->nama ?? "Document #{$document->id}",
			]);
			$documentAdministration->passIfComplete($nik);
		});

		return $this->jsonTrue(['data' => $this->fresh($documentAdministration), 'message' => 'Document approved.']);
	}

	/**
	 * POST /document-administrations/{id}/documents/{item}/reject {alasan, uploaded_at} — an uploaded document, or an
	 * approved one (undoing the approval). The candidate sees the reason and uploads again.
	 */
	public function reject(DocumentReviewRequest $request, TrnDocumentAdministrationModel $documentAdministration, int $item)
	{
		$document = $this->item($documentAdministration, $item);
		if ($reason = $this->cannotChange($documentAdministration)) return $this->jsonFalse($reason, 409);
		if (!in_array($document->status, [DocumentStatus::Uploaded, DocumentStatus::Approved], true)) {
			return $this->jsonFalse("A document that is {$document->status->value} cannot be rejected.", 409);
		}
		if ($reason = $this->staleReview($document, $request)) return $this->jsonFalse($reason, 409);

		DB::transaction(function () use ($document, $documentAdministration, $request) {
			$document->update([
				...$this->review(DocumentStatus::Rejected, $this->nik($request)),
				'alasan_ditolak' => $request->validated('alasan'),
			]);
			CandidateHistory::log($documentAdministration->candidate, CandidateAction::DocumentRejected, RecruitmentStep::DocumentAdministration, [
				'reference' => $documentAdministration->id,
				'note' => ($document->dokumen?->nama ?? "Document #{$document->id}") . ': ' . $request->validated('alasan'),
			]);
			// a rejected optional document no longer holds the request
			$documentAdministration->passIfComplete($this->nik($request));
		});

		return $this->jsonTrue(['data' => $this->fresh($documentAdministration), 'message' => 'Document rejected.']);
	}

	/**
	 * PUT /document-administrations/{id}/documents/{item}/data {data} — HR corrects the typed data of an approved KTP or KK (a wrong
	 * digit, or data that is missing) until the candidate is sent to HRIS, also once the request has passed. The file and its status
	 * stay. The timeline names the fields, not the values (a KTP number does not belong in a note).
	 */
	public function correctData(Request $request, TrnDocumentAdministrationModel $documentAdministration, int $item)
	{
		$candidate = $documentAdministration->candidate;
		if (!in_array($documentAdministration->status, [DocumentAdministrationStatus::Open, DocumentAdministrationStatus::Passed], true)) {
			return $this->jsonFalse("A document request that is {$documentAdministration->status->value} can no longer change.", 409);
		}
		if (!$candidate->isInProcess()) return $this->jsonFalse("The documents of a candidate who is {$candidate->status_rekrutmen->value} can no longer change.", 409);

		$document = $this->item($documentAdministration, $item);
		$code = $document->kode_dokumen;
		if (!in_array($code, DocumentData::CORRECTABLE, true)) return $this->jsonFalse('Only the data of the KTP and the Kartu Keluarga can be corrected here.', 400);
		if ($document->status !== DocumentStatus::Approved) return $this->jsonFalse('Only the data of an approved document is corrected here. Review the document first.', 409);

		[$data, $errors] = DocumentData::validate($code, DocumentData::fromRequest($request->input('data')), $candidate);
		if ($errors) return $this->jsonFalse(['message' => 'Please check the data of this document.', 'data' => $errors], 400);

		$nik = $this->nik($request);
		$changed = DB::transaction(function () use ($documentAdministration, $document, $candidate, $code, $data, $nik) {
			$before = $documentAdministration->items()->lockForUpdate()->findOrFail($document->id)->data;
			$changed = DocumentData::changed($code, $before, $data);
			if (!$changed) return [];
			$document->update(['data' => $data, 'updated_by' => $nik]);

			// a WNI's NPWP is the NIK on the KTP: it follows the corrected NIK
			if ($code === 'KTP' && in_array('nik', $changed, true) && filled($before['nik'] ?? null)) {
				$npwp = $documentAdministration->items()->where('kode_dokumen', 'NPWP')->lockForUpdate()->first();
				if ($npwp && ($npwp->data['warga_negara'] ?? 'WNI') === 'WNI' && ($npwp->data['no_npwp'] ?? null) === $before['nik']) {
					$npwp->update(['data' => [...$npwp->data, 'no_npwp' => $data['nik']], 'updated_by' => $nik]);
				}
			}
			CandidateHistory::log($candidate, CandidateAction::DocumentDataCorrected, RecruitmentStep::DocumentAdministration, [
				'reference' => $documentAdministration->id, 'quiet' => true,
				'note' => ($document->dokumen?->nama ?? $code) . ': ' . implode(', ', $changed),
			]);

			return $changed;
		});

		return $this->jsonTrue(['data' => $this->fresh($documentAdministration), 'message' => $changed ? 'Document data corrected.' : 'Nothing changed.']);
	}

	/** GET /document-administrations/{id}/documents/{item}/file */
	public function file(TrnDocumentAdministrationModel $documentAdministration, int $item)
	{
		$document = $this->item($documentAdministration, $item);

		return $this->downloadFrom(CandidateFiles::diskOf($document->file_url, TrnDocumentAdministrationItemModel::DISK), $document->file_url, 'Document not found.', [], $document->nama_file);
	}

	/** The request's own document; another request's answers 404. */
	private function item(TrnDocumentAdministrationModel $documentAdministration, int $item): TrnDocumentAdministrationItemModel
	{
		return $documentAdministration->items()->findOrFail($item);
	}

	/** Why the documents or the outcome of this request cannot change, or null when they can. */
	private function cannotChange(TrnDocumentAdministrationModel $documentAdministration): ?string
	{
		if (!$documentAdministration->isOpen()) {
			return "A document request that is {$documentAdministration->status->value} can no longer change.";
		}
		$candidate = $documentAdministration->candidate;

		return $candidate->isInProcess() ? null : "The documents of a candidate who is {$candidate->status_rekrutmen->value} can no longer change.";
	}

	/** The candidate uploaded a new file after HR opened the one they are reviewing. */
	private function staleReview(TrnDocumentAdministrationItemModel $document, DocumentReviewRequest $request): ?string
	{
		return $document->isSameUpload($request->validated('uploaded_at'))
			? null
			: 'The candidate uploaded a new file. Please check it again.';
	}

	private function review(DocumentStatus $status, ?string $nik): array
	{
		return ['status' => $status, 'reviewed_at' => now(resolve('app_timezone')), 'reviewed_by' => $nik, 'updated_by' => $nik];
	}

	private function fresh(TrnDocumentAdministrationModel $documentAdministration): TrnDocumentAdministrationModel
	{
		return $documentAdministration->refresh()->load('items.dokumen');
	}
}
