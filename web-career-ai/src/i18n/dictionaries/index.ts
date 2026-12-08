import type { Locale } from "../config";
import { en, type Dict } from "./en";
import { id } from "./id";

export const dictionaries: Record<Locale, Dict> = { en, id };
export type { Dict };
