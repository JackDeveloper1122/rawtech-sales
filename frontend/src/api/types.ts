export type Region = 'US' | 'UK' | 'AU';
export type Category = 'ebook' | 'website';
export type MessageAuthor = 'visitor' | 'agent' | 'human' | 'note';

export interface Rep {
  id: number;
  name: string;
  real_name?: string;
  pseudo_name?: string | null;
  email: string;
  role: 'admin' | 'rep';
  category: Category | null;
  region: Region | null;
  shift_start: string | null;
  shift_end: string | null;
  status: string;
  presence: 'online' | 'away' | 'offline';
}

export interface ApiVisitor {
  id: string;
  name: string;
  email: string | null;
  phone: string | null;
  notes: string | null;
  tags: string[];
  color: string;
  brand_id: number;
  brand: string;
  region: Region;
  lead_score: number;
  lead_label: 'Hot' | 'Warm' | 'Cold' | '-';
  lead: { need?: string; stage?: string; budget?: string };
  path: string[];
  viewing: string | null;
  viewing_url?: string | null;
  referrer?: string | null;
  ip?: string | null;
  location?: { city?: string; region?: string; country?: string; country_name?: string; lat?: number; lng?: number; timezone?: string } | null;
  browser?: string | null;
  os?: string | null;
  device?: string | null;
  online?: boolean;
  visits: number;
  time_on_site: number;
  last_seen_at: string | null;
  state: 'chatting' | 'browsing';
  served_by: string | null;
  conversation_id: number | null;
}

export interface ApiMessage {
  id: number;
  author: MessageAuthor;
  name: string;
  text: string;
  sent_at: string;
  time: string;
  queued?: boolean;
}

export interface Approval {
  amount: number;
  formatted: string;
  lines: { label: string; amount: number }[];
  breakdown: string;
  needs_approval: boolean;
  reason: string | null;
  rule: string | null;
}

export interface ApiBrand {
  id: number;
  key: string;
  name: string;
  url: string;
  category: Category;
  region: Region;
  agent: string | null;
  status: 'draft' | 'live' | 'prices_changed' | 'paused';
  synced_at: string | null;
  plans_count: number;
  chats_today: number;
  profile?: Record<string, unknown>;
  currency?: string;
  plans?: { id: number; name: string; price: number; floor: number | null; regular_price?: number | null; regular_text?: string | null; price_text: string; floor_text: string; features: string[] }[];
  add_ons?: { id: number; name: string; price: number; price_text: string; unit: string }[];
  snippet?: string;
}

export interface ApiConversation {
  id: number;
  visitor: ApiVisitor;
  brand: ApiBrand;
  owner: 'agent' | 'human';
  status: 'open' | 'closed' | 'won' | 'lost';
  ai_agent: string;
  rep: string | null;
  approval: Approval | null;
  needs_rep: string | null;
  needs_rep_note: string | null;
  hot: boolean;
  reply_due: string | null;
  won_amount: string | null;
  messages: ApiMessage[];
  past_chats: { id: number; status: string; date: string; won_amount: string | null }[];
}

export interface TeamRow {
  id: string;
  name: string;
  kind: 'rep' | 'agent';
  presence: 'online' | 'away' | 'offline';
  status: string;
  shift?: string | null;
  active_chats: number;
  won: number;
  revenue: string[];
  covers: string;
}

export interface HomeData {
  stats: { chats: number; handled_by_ai: number; taken_over: number; won: number; revenue: string[] };
  attention: { conversation_id: number; visitor_id: string; visitor: string; why: string; kind: string; brand: string; served_by: string; waiting_since: string }[];
  team: TeamRow[];
}

export interface VisitorsData {
  served: ApiVisitor[];
  browsing: ApiVisitor[];
  total: number;
}

export interface HistoryRow {
  id: number;
  visitor: string;
  brand: string;
  served_by: string;
  status: 'open' | 'closed' | 'won' | 'lost';
  won_amount: string | null;
  messages: number;
  preview: string;
  date: string;
}

export interface SettingsData {
  agents: { category: Category; label: string; names: Partial<Record<Region, string>>; tone: string | null }[];
  reps: Rep[];
  shortcuts: { id: number; trigger: string; body: string }[];
  pricing_rules: { id: number; region: Region; category: Category; max_discount_pct: number; approval_over: number; approval_over_text: string; description: string }[];
  regions: { code: Region; name: string; currency: string; symbol: string }[];
}

export interface AiState {
  provider: 'anthropic' | 'gemini' | null;
  provider_label: string;
  chat_model: string | null;
  smart_model: string | null;
  budget: { limit: number; spent: number; level: 'ok' | 'saver' | 'stop'; chats: number; replies: number };
  last_error: { message: string; at: string } | null;
  instructions?: string;
  ok?: boolean;
  message?: string;
}
