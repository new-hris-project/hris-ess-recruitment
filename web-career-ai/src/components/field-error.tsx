import { cn } from "@/lib/format";

/** Pesan error kecil di bawah isian form. Tidak merender apa pun bila tidak ada pesan. */
export function FieldError({ message, className, id }: { message?: string; className?: string; id?: string }) {
  if (!message) return null;
  return (
    <p id={id} role="alert" className={cn("text-[12.5px] text-danger-dark", className)}>
      {message}
    </p>
  );
}
