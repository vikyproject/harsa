import { inject } from "vue";

export const EVENT_KEY = Symbol("event-context");

/** Dipakai oleh setiap tab: { event, canManage, reload, setEvent } */
export function useEventContext() {
  const context = inject(EVENT_KEY);
  if (!context)
    throw new Error(
      "useEventContext hanya boleh dipakai di dalam halaman detail event.",
    );
  return context;
}
