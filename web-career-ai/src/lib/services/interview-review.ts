import "server-only";
import { apiCall } from "../api/portal-client";
import type { InterviewReviewStatus } from "../interview-review-types";
import { validToken } from "./interview-form";

/** Status link persetujuan (tanpa data kandidat): null bila link tidak ditemukan. */
export async function getInterviewReviewStatus(token: string): Promise<InterviewReviewStatus | null> {
  if (!validToken(token)) return null;
  const res = await apiCall<InterviewReviewStatus>("portal", `/interview-review/${token}`);
  return res.ok ? res.data : null;
}
