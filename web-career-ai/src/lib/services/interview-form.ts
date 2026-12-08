import "server-only";
import { apiCall } from "../api/portal-client";
import type { InterviewFormStatus } from "../interview-form-types";

/** Token di URL hanya huruf & angka (sama dengan route API); selain itu langsung dianggap tidak ditemukan. */
export function validToken(token: string) {
  return /^[A-Za-z0-9]{32,64}$/.test(token);
}

/** Status link (tanpa data kandidat): null bila link tidak ditemukan. */
export async function getInterviewFormStatus(token: string): Promise<InterviewFormStatus | null> {
  if (!validToken(token)) return null;
  const res = await apiCall<InterviewFormStatus>("portal", `/interview-form/${token}`);
  return res.ok ? res.data : null;
}
