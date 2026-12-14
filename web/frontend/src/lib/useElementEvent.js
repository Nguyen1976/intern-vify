import { useEffect, useRef } from 'react';

/**
 * Nghe sự kiện DOM (change, input…) của một web component Polaris (s-switch, s-text-field, s-choice-list…)
 * qua ref, không phụ thuộc cách React map prop onChange cho custom element.
 *   const ref = useElementEvent('change', (e) => setValue(e.currentTarget.value));
 *   <s-text-field ref={ref} />
 */
export function useElementEvent(eventName, handler) {
    const ref = useRef(null);
    const handlerRef = useRef(handler);
    handlerRef.current = handler;

    useEffect(() => {
        const el = ref.current;
        if (!el) return undefined;
        const listener = (event) => handlerRef.current(event);
        el.addEventListener(eventName, listener);
        return () => el.removeEventListener(eventName, listener);
    }, [eventName]);

    return ref;
}
