import { useState } from "react";
import {
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  ChevronLeft,
  ChevronRight,
  Inbox,
} from "lucide-react";
import { SearchBox } from "./ManagementUI";

const collator = new Intl.Collator("id", {
  numeric: true,
  sensitivity: "base",
});

export function DataTable({
  rows,
  columns,
  renderRow,
  searchLabel,
  action,
  filters,
  empty = "Belum ada data.",
  initialSort,
  filterKey,
  detailedPagination = false,
}) {
  const [query, setQuery] = useState("");
  const [size, setSize] = useState(10);
  const [position, setPosition] = useState({ page: 1, filterKey });
  const page = position.filterKey === filterKey ? position.page : 1;
  const setPage = (page) => setPosition({ page, filterKey });
  const [sort, setSort] = useState(initialSort);
  const match = query.trim().toLocaleLowerCase("id");
  const filtered = rows.filter(
    (row) =>
      !match ||
      columns.some(
        ({ value, searchValue = value }) =>
          searchValue &&
          String(searchValue(row) ?? "")
            .toLocaleLowerCase("id")
            .includes(match),
      ),
  );
  if (sort) {
    const value = columns[sort.index].value;
    filtered.sort((a, b) => {
      const x = value(a),
        y = value(b);
      const result =
        typeof x === "number" && typeof y === "number"
          ? x - y
          : collator.compare(x, y);
      return sort.desc ? -result : result;
    });
  }
  const total = filtered.length;
  const pages = Math.max(1, Math.ceil(total / size));
  const current = Math.min(page, pages);
  const start = (current - 1) * size;
  const visible = filtered.slice(start, start + size);
  const numbers = Array.from({ length: pages }, (_, i) => i + 1).filter(
    (p) => detailedPagination
      ? p <= 3 || p > pages - 3 || Math.abs(p - current) <= 1
      : p === 1 || p === pages || Math.abs(p - current) <= 1,
  );
  return (
    <section className="cs-card data-list">
      <div className="list-tools">
        <label className="list-size">
          Tampilkan
          <select
            aria-label="Jumlah baris"
            onChange={(e) => {
              setSize(Number(e.target.value));
              setPage(1);
            }}
            value={size}
          >
            {[10, 25, 50, 100].map((n) => (
              <option key={n}>{n}</option>
            ))}
          </select>
          baris
        </label>
        <label className="mobile-sort">
          Urutkan
          <select
            aria-label="Urutan tabel"
            value={sort ? sort.index + ":" + Number(sort.desc) : ""}
            onChange={(event) => {
              const [index, desc] = event.target.value.split(":");
              setSort(
                index
                  ? { index: Number(index), desc: desc === "1" }
                  : undefined,
              );
              setPage(1);
            }}
          >
            <option value="">Default</option>
            {columns.flatMap(({ title, value, sortable = Boolean(value) }, index) =>
              sortable
                ? [
                    <option key={index + "a"} value={index + ":0"}>
                      {title} ↑
                    </option>,
                    <option key={index + "d"} value={index + ":1"}>
                      {title} ↓
                    </option>,
                  ]
                : [],
            )}
          </select>
        </label>
        <div className="list-tools-right">
          {filters}
          <SearchBox
            label={searchLabel}
            value={query}
            onChange={(value) => {
              setQuery(value);
              setPage(1);
            }}
          />
          {action}
        </div>
      </div>
      <div className="mg-scroll">
        <table className="mg-table mg-card-table">
          <thead>
            <tr>
              {columns.map(({ title, value, sortable = Boolean(value) }, index) => {
                const active = sort?.index === index;
                const Icon = active
                  ? sort.desc
                    ? ArrowDown
                    : ArrowUp
                  : ArrowUpDown;
                return (
                  <th
                    key={title}
                    scope="col"
                    aria-sort={
                      active
                        ? sort.desc
                          ? "descending"
                          : "ascending"
                        : undefined
                    }
                  >
                    {sortable ? (
                      <button
                        className="sort-button"
                        onClick={() => {
                          setSort({ index, desc: active && !sort.desc });
                          setPage(1);
                        }}
                      >
                        {title}
                        <Icon size={13} />
                      </button>
                    ) : (
                      title
                    )}
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody>{visible.map(renderRow)}</tbody>
        </table>
        {!total && (
          <p className="mg-empty">
            <Inbox size={21} />
            {match || rows.length ? "Tidak ada data yang cocok." : empty}
          </p>
        )}
      </div>
      <footer className={detailedPagination ? "list-footer list-footer-detailed" : "list-footer"}>
        <span aria-live="polite">
          {detailedPagination ? (
            <>Showing <strong>{total ? start + 1 : 0}</strong> to <strong>{start + visible.length}</strong> of <strong>{total}</strong> entries</>
          ) : total
            ? start +
              1 +
              "–" +
              (start + visible.length) +
              " dari " +
              total +
              " data"
            : "0 data"}
        </span>
        <nav aria-label="Halaman tabel">
          <button
            aria-label="Halaman sebelumnya"
            disabled={current === 1}
            onClick={() => setPage(current - 1)}
          >
            <ChevronLeft size={16} />
          </button>
          {numbers.map((n, i) => (
            <span key={n}>
              {n - numbers[i - 1] > 1 && <span className="page-gap" aria-hidden="true">…</span>}
              <button
                aria-label={"Halaman " + n}
                aria-current={current === n ? "page" : undefined}
                onClick={() => setPage(n)}
              >
                {n}
              </button>
            </span>
          ))}
          <button
            aria-label="Halaman berikutnya"
            disabled={current === pages}
            onClick={() => setPage(current + 1)}
          >
            <ChevronRight size={16} />
          </button>
        </nav>
      </footer>
    </section>
  );
}
