export type Region = 'US' | 'UK' | 'AU';
export type Category = 'ebook' | 'website';
export type AgentKind = 'ai' | 'rep';
export type Presence = 'online' | 'away' | 'offline';

export interface Brand {
  id: string;
  name: string;
  category: Category;
  region: Region;
  agentName: string;
  plans: number;
  chatsToday: number;
  lastSynced: string;
  status: 'live' | 'prices_changed';
}

export interface TeamMember {
  id: string;
  name: string;
  kind: AgentKind;
  presence: Presence;
  category: Category;
  region: Region;
  shift?: string;
  activeChats: number;
  servedToday: number;
  takenOverToday?: number;
  wonToday: number;
  revenueToday: string;
  avgReply: string;
}

export type MessageAuthor = 'visitor' | 'agent' | 'human' | 'note';

export interface ChatMessage {
  id: string;
  author: MessageAuthor;
  text: string;
  time: string;
}

export interface PriceApproval {
  total: string;
  lines: { label: string; amount: string }[];
  discount: string;
  rule: string;
}

export interface Visitor {
  id: string;
  name: string;
  initials: string;
  color: string;
  location: string;
  online: string;
  viewing: string;
  pagesViewed: number;
  brandId: string;
  servedBy: string | null;
  lead: { score: number; label: 'Hot' | 'Warm' | 'Cold' } | null;
  visits: number;
  activity: 'served' | 'browsing';
  notes?: string;
  tags?: string[];
  need?: string;
  stage?: string;
  budget?: string;
  path?: string[];
}

export interface Conversation {
  visitorId: string;
  aiAgent: string;
  rep: string;
  owner: 'agent' | 'human';
  messages: ChatMessage[];
  approval: PriceApproval | null;
  pastChats: number;
}

export interface HistoryRow {
  id: string;
  name: string;
  agent: string;
  brand: string;
  time: string;
  result: string;
  resultTone?: 'won' | 'lost';
  messages: number;
  preview: string;
}

export interface Shortcut {
  key: string;
  text: string;
  used: number;
}
