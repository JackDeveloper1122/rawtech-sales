import type { ReactNode } from 'react';
import type { ApiVisitor } from '../api/types';

/** Place name like "Sydney, New South Wales, Australia". */
export function placeName(v: Pick<ApiVisitor, 'location'>): string {
  const l = v.location;
  if (!l) return '-';
  return [l.city, l.region, l.country_name ?? l.country].filter(Boolean).join(', ') || '-';
}

/** Visitor's local time, from their location's time zone. */
function localTime(tz?: string): string | null {
  if (!tz) return null;
  try { return new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', timeZone: tz }); } catch { return null; }
}

function host(url?: string | null): string {
  if (!url) return '-';
  try { return new URL(url).hostname.replace(/^www\./, ''); } catch { return url; }
}

/** Location, map, IP, device and current page: the visitor info panel reps know from Zendesk. */
export function VisitorDetails({ visitor, mapHeight = 140 }: { visitor: ApiVisitor; mapHeight?: number }) {
  const l = visitor.location;
  const hasMap = l?.lat != null && l?.lng != null;
  const d = 0.35;
  const mapSrc = hasMap
    ? `https://www.openstreetmap.org/export/embed.html?bbox=${l!.lng! - d * 1.6},${l!.lat! - d},${l!.lng! + d * 1.6},${l!.lat! + d}&layer=mapnik&marker=${l!.lat},${l!.lng}`
    : null;
  const time = localTime(l?.timezone);

  const rows: [string, ReactNode][] = [
    ['Location', placeName(visitor)],
    ['Local time', time ?? '-'],
    ['IP address', visitor.ip ?? '-'],
    ['Browser', visitor.browser ?? '-'],
    ['Platform', [visitor.os, visitor.device].filter(Boolean).join(' · ') || '-'],
    ['Viewing', visitor.viewing_url
      ? <a href={visitor.viewing_url} target="_blank" rel="noreferrer" title={visitor.viewing_url}>{visitor.viewing ?? visitor.viewing_url}</a>
      : (visitor.viewing ?? '-')],
    ['Came from', visitor.referrer ? <a href={visitor.referrer} target="_blank" rel="noreferrer" title={visitor.referrer}>{host(visitor.referrer)}</a> : 'Direct'],
  ];

  return (
    <div className="side-box visitor-info">
      <b>Visitor info</b>
      {mapSrc && (
        <iframe
          title={`Map: ${placeName(visitor)}`}
          src={mapSrc}
          loading="lazy"
          style={{ width: '100%', height: mapHeight, border: 0, borderRadius: 4, margin: '4px 0' }}
        />
      )}
      <dl className="info-list">
        {rows.map(([k, val]) => (
          <div key={k}><dt>{k}</dt><dd>{val}</dd></div>
        ))}
      </dl>
      <a href="https://db-ip.com" target="_blank" rel="noreferrer" className="faint" style={{ fontSize: 11 }}>IP geolocation by DB-IP</a>
    </div>
  );
}
