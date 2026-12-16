import { useEffect, useState } from "react";
import { initialOperations } from "./operations.js";
import { laravelMode } from "./serverApi.js";

const key = "campus-space.operations.v1";
function read() {
  const raw = localStorage.getItem(key);
  return raw ? { ...initialOperations, ...JSON.parse(raw) } : initialOperations;
}
export function useOperations(catalog) {
  const [data, setData] = useState(() => laravelMode ? initialOperations : read());
  const [now, setNow] = useState(Date.now);
  useEffect(() => {
    const update = (e) => {
      if (!laravelMode && (!e.key || e.key === key)) setData(read());
    };
    window.addEventListener("storage", update);
    const timer = setInterval(() => setNow(Date.now()), 15000);
    return () => {
      window.removeEventListener("storage", update);
      clearInterval(timer);
    };
  }, []);
  async function save(transform) {
    if (laravelMode) return catalog.save(current => ({
      ...current, tickets:transform({...initialOperations,tickets:current.tickets}).tickets,
    }));
    const change = () => {
      const next = transform(read());
      localStorage.setItem(key, JSON.stringify(next));
      setData(next);
      setNow(Date.now());
    };
    if (navigator.locks) await navigator.locks.request(key, change);
    else change();
    return true;
  }
  return { data:laravelMode ? {...initialOperations,tickets:catalog.tickets} : data, now, save };
}
