import { useEffect, useState } from "react";
import { initialOperations } from "./operations.js";

const key = "campus-space.operations.v1";
function read() {
  const raw = localStorage.getItem(key);
  return raw ? { ...initialOperations, ...JSON.parse(raw) } : initialOperations;
}
export function useOperations() {
  const [data, setData] = useState(read);
  const [now, setNow] = useState(Date.now);
  useEffect(() => {
    const update = (e) => {
      if (!e.key || e.key === key) setData(read());
    };
    window.addEventListener("storage", update);
    const timer = setInterval(() => setNow(Date.now()), 15000);
    return () => {
      window.removeEventListener("storage", update);
      clearInterval(timer);
    };
  }, []);
  async function save(transform) {
    const change = () => {
      const next = transform(read());
      localStorage.setItem(key, JSON.stringify(next));
      setData(next);
      setNow(Date.now());
    };
    if (navigator.locks) await navigator.locks.request(key, change);
    else change();
  }
  return { data, now, save };
}
