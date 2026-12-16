import { Children, cloneElement, useId } from "react";
import { Search, Inbox, Pencil, Trash2 } from "lucide-react";
import { Link } from "react-router-dom";

export function Panel({ title, children, tools }) {
  return (
    <section className="cs-card mg-panel">
      <header className="mg-panel-head">
        <h2>{title}</h2>
        {tools}
      </header>
      {children}
    </section>
  );
}
export function SearchBox({ label, value, onChange }) {
  return (
    <label className="mg-search">
      <Search size={17} />
      <input
        type="search"
        aria-label={label}
        placeholder={label + "…"}
        value={value}
        onChange={(e) => onChange(e.target.value)}
      />
    </label>
  );
}
export function GridTable({ columns, children, empty }) {
  return (
    <div className="mg-scroll">
      <table className="mg-table summary-table">
        <thead>
          <tr>
            {columns.map((col) => (
              <th scope="col" key={col}>
                {col}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {Children.map(
            children,
            (row) =>
              row &&
              cloneElement(
                row,
                {},
                Children.map(
                  row.props.children,
                  (cell, index) =>
                    cell &&
                    cloneElement(cell, { "data-label": columns[index] }),
                ),
              ),
          )}
        </tbody>
      </table>
      {empty && (
        <p className="mg-empty">
          <Inbox size={22} />
          {empty}
        </p>
      )}
    </div>
  );
}
export function RowActions({ name, edit, onRemove }) {
  return (
    <div className="mg-actions">
      {edit && (
        <Link
          className="mg-icon-btn"
          to={edit}
          aria-label={"Ubah " + name}
          title={"Ubah " + name}
        >
          <Pencil size={16} />
        </Link>
      )}
      {onRemove && (
        <button
          className="mg-icon-btn danger"
          type="button"
          onClick={onRemove}
          aria-label={"Hapus " + name}
          title={"Hapus " + name}
        >
          <Trash2 size={16} />
        </button>
      )}
    </div>
  );
}
export function Field({ label, optional, children }) {
  const id = useId();
  return (
    <div>
      <label htmlFor={id} className="cs-form-label">
        {label}
        {optional && <small className="mg-optional">Opsional</small>}
      </label>
      {cloneElement(children, { id })}
    </div>
  );
}
export function Badge({ active, children }) {
  return (
    <span className="mg-badge" data-active={active}>
      <i />
      {children}
    </span>
  );
}

export function Metrics({ items }) {
  return (
    <div className="metric-grid">
      {items.map(([Icon, label, value, tone = "brand", to]) => {
        const Tag = to ? Link : "div";
        return (
          <Tag className="cs-stat-card" key={label} data-tone={tone} to={to}>
            <span className="cs-stat-card-label">{label}</span>
            <span className="cs-icon-chip">
              <Icon size={17} />
            </span>
            <span className="cs-stat-card-value">{value}</span>
          </Tag>
        );
      })}
    </div>
  );
}
