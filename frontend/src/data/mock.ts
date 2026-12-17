// Sample data for the UI. Every export here will be replaced by a call to the Laravel API.
import type { Brand, Conversation, HistoryRow, Shortcut, TeamMember, Visitor } from './types';

export const currentUser = { id: 'harry', name: 'Harry', initials: 'H' };

export const agentNames = {
  ebook: { US: 'Emily', UK: 'Charlotte', AU: 'Chloe' },
  website: { US: 'Jake', UK: 'Oliver', AU: 'Liam' },
} as const;

export const brands: Brand[] = [
  { id: 'pagecraft-uk', name: 'PageCraft Books UK', category: 'ebook', region: 'UK', agentName: 'Charlotte', plans: 3, chatsToday: 24, lastSynced: '2 hrs ago', status: 'live' },
  { id: 'inkwell', name: 'Inkwell Writers', category: 'ebook', region: 'US', agentName: 'Emily', plans: 4, chatsToday: 11, lastSynced: '1 hr ago', status: 'live' },
  { id: 'storyline-au', name: 'Storyline AU', category: 'ebook', region: 'AU', agentName: 'Chloe', plans: 3, chatsToday: 5, lastSynced: '4 hrs ago', status: 'live' },
  { id: 'pixelforge', name: 'Pixelforge', category: 'website', region: 'US', agentName: 'Jake', plans: 5, chatsToday: 9, lastSynced: '30 mins ago', status: 'live' },
  { id: 'webcraft-uk', name: 'Webcraft UK', category: 'website', region: 'UK', agentName: 'Oliver', plans: 4, chatsToday: 16, lastSynced: '3 hrs ago', status: 'prices_changed' },
  { id: 'sitesmith-au', name: 'SiteSmith AU', category: 'website', region: 'AU', agentName: 'Liam', plans: 3, chatsToday: 3, lastSynced: '5 hrs ago', status: 'live' },
];

export const team: TeamMember[] = [
  { id: 'harry', name: 'Harry', kind: 'rep', presence: 'online', category: 'ebook', region: 'UK', shift: '1 pm – 10 pm', activeChats: 2, servedToday: 9, wonToday: 4, revenueToday: '£1,640', avgReply: '38 sec' },
  { id: 'grace', name: 'Grace', kind: 'rep', presence: 'online', category: 'website', region: 'UK', shift: '1 pm – 10 pm', activeChats: 1, servedToday: 6, wonToday: 3, revenueToday: '£2,900', avgReply: '45 sec' },
  { id: 'charlotte', name: 'Charlotte', kind: 'ai', presence: 'online', category: 'ebook', region: 'UK', activeChats: 3, servedToday: 21, takenOverToday: 5, wonToday: 5, revenueToday: '£1,980', avgReply: '4 sec' },
  { id: 'oliver', name: 'Oliver', kind: 'ai', presence: 'online', category: 'website', region: 'UK', activeChats: 2, servedToday: 14, takenOverToday: 3, wonToday: 2, revenueToday: '£2,100', avgReply: '5 sec' },
  { id: 'emily', name: 'Emily', kind: 'ai', presence: 'online', category: 'ebook', region: 'US', activeChats: 1, servedToday: 9, takenOverToday: 2, wonToday: 1, revenueToday: '$449', avgReply: '4 sec' },
  { id: 'jake', name: 'Jake', kind: 'ai', presence: 'online', category: 'website', region: 'US', activeChats: 1, servedToday: 7, takenOverToday: 1, wonToday: 1, revenueToday: '$3,200', avgReply: '5 sec' },
  { id: 'ryan', name: 'Ryan', kind: 'rep', presence: 'offline', category: 'website', region: 'US', shift: '6 pm – 3 am', activeChats: 0, servedToday: 0, wonToday: 0, revenueToday: '-', avgReply: '-' },
  { id: 'megan', name: 'Megan', kind: 'rep', presence: 'offline', category: 'ebook', region: 'US', shift: '6 pm – 3 am', activeChats: 0, servedToday: 0, wonToday: 0, revenueToday: '-', avgReply: '-' },
  { id: 'zoe', name: 'Zoe', kind: 'rep', presence: 'offline', category: 'ebook', region: 'AU', shift: '4 am – 1 pm', activeChats: 0, servedToday: 0, wonToday: 0, revenueToday: '-', avgReply: '-' },
  { id: 'mitch', name: 'Mitch', kind: 'rep', presence: 'offline', category: 'website', region: 'AU', shift: '4 am – 1 pm', activeChats: 0, servedToday: 0, wonToday: 0, revenueToday: '-', avgReply: '-' },
];

export const visitors: Visitor[] = [
  {
    id: 'v-4821', name: 'Tom Hughes', initials: 'TH', color: '#C0392B', location: 'Manchester, UK', online: '7 mins',
    viewing: 'Pricing | PageCraft Books UK', pagesViewed: 3, brandId: 'pagecraft-uk', servedBy: 'Charlotte (AI)',
    lead: { score: 84, label: 'Hot' }, visits: 2, activity: 'served',
    notes: 'Fitness studio owner. Wants guide for new members.', tags: ['ebook', 'custom_package'],
    need: '60 pages + audiobook', stage: 'Custom pricing', budget: 'Not shared',
    path: ['google.co.uk', 'Home | PageCraft Books UK', 'Pricing | PageCraft Books UK'],
  },
  {
    id: 'v-4819', name: 'Jess T.', initials: 'JT', color: '#2E7D4F', location: 'Austin, US', online: '4 mins',
    viewing: 'Samples | Inkwell Writers', pagesViewed: 2, brandId: 'inkwell', servedBy: 'Emily (AI)',
    lead: { score: 63, label: 'Warm' }, visits: 1, activity: 'served',
    tags: ['ebook'], need: 'Coaching e-book', stage: 'Pitch', budget: '$449', path: ['instagram.com', 'Samples | Inkwell Writers'],
  },
  {
    id: 'v-4817', name: 'Mike R.', initials: 'MR', color: '#1F4E79', location: 'Denver, US', online: '11 mins',
    viewing: 'Checkout | Pixelforge', pagesViewed: 5, brandId: 'pixelforge', servedBy: 'Ryan',
    lead: { score: 90, label: 'Hot' }, visits: 3, activity: 'served',
    tags: ['website'], need: '5-page roofing site', stage: 'Closing', budget: '$3,200', path: ['google.com', 'Checkout | Pixelforge'],
  },
  { id: 'v-77717081', name: '#77717081', initials: '#', color: '#8A9096', location: 'Perth, AU', online: '3 mins', viewing: 'Home | SiteSmith AU', pagesViewed: 1, brandId: 'sitesmith-au', servedBy: null, lead: null, visits: 0, activity: 'browsing' },
  { id: 'v-66840094', name: '#66840094', initials: '#', color: '#8A9096', location: 'Sydney, AU', online: '1 min', viewing: 'Packages | Storyline AU', pagesViewed: 2, brandId: 'storyline-au', servedBy: null, lead: null, visits: 1, activity: 'browsing' },
  { id: 'v-41788052', name: '#41788052', initials: '#', color: '#8A9096', location: 'Leeds, UK', online: '6 mins', viewing: 'Portfolio | Webcraft UK', pagesViewed: 4, brandId: 'webcraft-uk', servedBy: null, lead: null, visits: 0, activity: 'browsing' },
];

export const conversations: Record<string, Conversation> = {
  'v-4821': {
    visitorId: 'v-4821', aiAgent: 'Charlotte', rep: 'Harry', owner: 'agent', pastChats: 1,
    approval: {
      total: '£720',
      lines: [
        { label: 'Pro plan, 40 pages', amount: '£399' },
        { label: '+20 pages', amount: '£160' },
        { label: 'Audiobook', amount: '£210' },
      ],
      discount: '6%',
      rule: 'UK e-book packages over £600 need a rep to approve.',
    },
    messages: [
      { id: 'm1', author: 'visitor', text: 'hi, do you lot write ebooks for businesses?', time: '4:05 PM' },
      { id: 'm2', author: 'agent', text: 'hiya Tom! yes, that’s exactly what we do. is it for your business or something personal?', time: '4:05 PM' },
      { id: 'm3', author: 'visitor', text: 'business, i run a fitness studio. maybe 60 pages, could you do an audiobook version too?', time: '4:09 PM' },
      { id: 'm4', author: 'agent', text: 'we can, yes. our Pro plan covers up to 40 pages at £399, so for 60 plus the audiobook i’d put a custom package together for you', time: '4:10 PM' },
      { id: 'm5', author: 'visitor', text: 'ok what would that come to', time: '4:11 PM' },
    ],
  },
  'v-4819': {
    visitorId: 'v-4819', aiAgent: 'Emily', rep: 'Megan', owner: 'agent', pastChats: 0, approval: null,
    messages: [
      { id: 'j1', author: 'visitor', text: 'hey, do you have samples of coaching ebooks?', time: '3:58 PM' },
      { id: 'j2', author: 'agent', text: 'hey Jess! for sure, what kind of coaching is it for?', time: '3:58 PM' },
      { id: 'j3', author: 'visitor', text: 'mindset coaching for small business owners', time: '4:00 PM' },
      { id: 'j4', author: 'agent', text: 'love that. here are two we did for business coaches, both about 30 pages', time: '4:00 PM' },
      { id: 'j5', author: 'visitor', text: 'can i see a sample?', time: '4:02 PM' },
    ],
  },
  'v-4817': {
    visitorId: 'v-4817', aiAgent: 'Jake', rep: 'Ryan', owner: 'human', pastChats: 2, approval: null,
    messages: [
      { id: 'k1', author: 'visitor', text: 'need a 5 page site for my roofing company before spring', time: '3:50 PM' },
      { id: 'k2', author: 'agent', text: 'got it Mike. are you mainly after more quote requests from the site?', time: '3:50 PM' },
      { id: 'k3', author: 'visitor', text: 'yes exactly', time: '3:52 PM' },
      { id: 'k4', author: 'human', text: 'perfect, the Business plan at $3,200 covers all 5 pages plus a quote form. want the link?', time: '3:58 PM' },
      { id: 'k5', author: 'visitor', text: 'ok sending the payment now', time: '4:01 PM' },
    ],
  },
};

export const shortcuts: Shortcut[] = [
  { key: '/split', text: 'happy to split it into two payments, half now and half on the first draft', used: 142 },
  { key: '/deadline', text: 'when would you need it by? that helps me lock in your writer', used: 118 },
  { key: '/samples', text: 'here are a few we’ve done for businesses like yours', used: 96 },
  { key: '/call', text: 'want me to have someone give you a quick call tomorrow?', used: 41 },
];

export const historyRows: HistoryRow[] = [
  { id: 'h1', name: 'Tom Hughes', agent: 'Charlotte (AI)', brand: 'PageCraft UK', time: '2 mins ago', result: 'Open', messages: 9, preview: 'hi, do you lot write ebooks for businesses? hiya Tom! yes, that’s exactly what we do…' },
  { id: 'h2', name: 'Ben C.', agent: 'Oliver (AI)', brand: 'Webcraft UK', time: '20 mins ago', result: 'Won £1,450', resultTone: 'won', messages: 14, preview: 'need a redesign for my shop, the current one is slow on mobile…' },
  { id: 'h3', name: '#66840094', agent: 'Emily (AI)', brand: 'Inkwell Writers', time: '27 mins ago', result: '-', messages: 3, preview: 'Is your manuscript ready to get published? May I know the genre of your book?' },
  { id: 'h4', name: 'Laura K.', agent: 'Harry', brand: 'PageCraft UK', time: '41 mins ago', result: 'Won £399', resultTone: 'won', messages: 18, preview: 'it’s a 4 part series, romantic thriller. can you publish all 4 together?' },
  { id: 'h5', name: '#55124610', agent: 'Chloe (AI)', brand: 'Storyline AU', time: '46 mins ago', result: '-', messages: 3, preview: 'just having a look, thanks' },
  { id: 'h6', name: 'Mike R.', agent: 'Ryan', brand: 'Pixelforge', time: '53 mins ago', result: 'Pending', messages: 22, preview: '5 page site for my roofing company, need it before spring…' },
  { id: 'h7', name: 'Sarah W.', agent: 'Liam (AI)', brand: 'SiteSmith AU', time: '2 hrs ago', result: 'Follow-up sent', messages: 7, preview: 'does that include hosting? we’re a small café in Perth' },
  { id: 'h8', name: 'Dan P.', agent: 'Jake (AI)', brand: 'Pixelforge', time: '2 hrs ago', result: 'Lost', resultTone: 'lost', messages: 11, preview: 'thanks but we went with another agency' },
  { id: 'h9', name: '#97963006', agent: 'Emily (AI)', brand: 'Inkwell Writers', time: '3 hrs ago', result: '-', messages: 3, preview: 'Is your manuscript ready to get published? Allow me to assist you.' },
  { id: 'h10', name: 'Priya S.', agent: 'Grace', brand: 'Webcraft UK', time: '4 hrs ago', result: 'Won £2,100', resultTone: 'won', messages: 26, preview: 'booking site for my salon with deposits…' },
];

export const pricingRules = [
  { category: 'E-book', region: 'US', maxDiscount: '10%', approvalAbove: '$800', split: 'Allowed, 2 parts' },
  { category: 'E-book', region: 'UK', maxDiscount: '10%', approvalAbove: '£600', split: 'Allowed, 2 parts' },
  { category: 'E-book', region: 'AU', maxDiscount: '10%', approvalAbove: 'A$1,200', split: 'Allowed, 2 parts' },
  { category: 'Website', region: 'US', maxDiscount: '8%', approvalAbove: '$3,000', split: 'Allowed, 3 parts' },
  { category: 'Website', region: 'UK', maxDiscount: '8%', approvalAbove: '£2,400', split: 'Allowed, 3 parts' },
  { category: 'Website', region: 'AU', maxDiscount: '8%', approvalAbove: 'A$4,500', split: 'Allowed, 3 parts' },
];

export const planPricesByRegion = {
  US: ['$249', '$449', '$799'],
  UK: ['£199', '£399', '£649'],
  AU: ['A$379', 'A$689', 'A$1,190'],
} as const;

export const brandById = (id: string) => brands.find((b) => b.id === id);
