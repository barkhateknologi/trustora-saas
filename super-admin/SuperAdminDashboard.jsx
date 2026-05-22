import { useState, useEffect, useCallback } from "react";
import { LineChart, Line, BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, PieChart, Pie, Cell, Area, AreaChart } from "recharts";
import { Users, Key, CreditCard, TrendingUp, AlertTriangle, CheckCircle, XCircle, Clock, BarChart2, Globe, Zap, Settings, LogOut, Bell, Search, Eye, Ban, RefreshCw, Download, Plus, Shield, Activity, DollarSign, Cpu, ChevronRight, Filter, MoreVertical, Send, Lock } from "lucide-react";

// ─── Mock Data ───────────────────────────────────────────────────────────────
const MOCK = {
  stats: {
    total_customers: 1284, active_licenses: 1097, total_subscribers: 4720000,
    total_sent: 28400000, mrr: 187600000, arr: 2251200000,
    pending_orders: 14, open_tickets: 8, failed_payments: 3,
  },
  revenue_trend: [
    {m:"Nov",v:142000000},{m:"Des",v:158000000},{m:"Jan",v:167000000},
    {m:"Feb",v:174000000},{m:"Mar",v:181000000},{m:"Apr",v:187600000},
  ],
  plan_dist: [
    {name:"Starter",v:412,color:"#378ADD"},{name:"Pro",v:389,color:"#7F77DD"},
    {name:"Agency",v:213,color:"#1D9E75"},{name:"Enterprise",v:83,color:"#D85A30"},
  ],
  customers: [
    {id:1,name:"PT Kompas Gramedia",email:"dev@kompas.id",plan:"enterprise",status:"active",subs:284211,sent:2104882,expires:"2025-12-31",domain:"kompas.id",mrr:1999000},
    {id:2,name:"Detik Network",email:"tech@detik.com",plan:"agency",status:"active",subs:192043,sent:1488201,expires:"2025-06-30",domain:"detik.com",mrr:799000},
    {id:3,name:"Tribun Digital",email:"admin@tribun.co.id",plan:"agency",status:"active",subs:148992,sent:982441,expires:"2025-09-14",domain:"tribun.co.id",mrr:799000},
    {id:4,name:"CV Berita Kini",email:"rina@liputan.id",plan:"pro",status:"active",subs:91402,sent:734100,expires:"2025-08-01",domain:"liputan.id",mrr:299000},
    {id:5,name:"Hendra Media",email:"hendra@beritaid.com",plan:"starter",status:"expiring",subs:12892,sent:84200,expires:"2025-05-21",domain:"beritaid.com",mrr:149000},
    {id:6,name:"Maya Digital",email:"maya@kabarku.id",plan:"pro",status:"suspended",subs:44120,sent:0,expires:"2024-12-01",domain:"kabarku.id",mrr:0},
    {id:7,name:"Portal Viral ID",email:"admin@viralid.net",plan:"pro",status:"active",subs:67801,sent:512000,expires:"2025-11-20",domain:"viralid.net",mrr:299000},
    {id:8,name:"News Flash Media",email:"cto@newsflash.id",plan:"starter",status:"active",subs:8200,sent:41200,expires:"2025-07-15",domain:"newsflash.id",mrr:149000},
  ],
  orders: [
    {id:"ORD-2025-001",customer:"PT Kompas Gramedia",plan:"enterprise",cycle:"yearly",amount:19990000,status:"paid",method:"Virtual Account BCA",date:"2025-01-15"},
    {id:"ORD-2025-002",customer:"Detik Network",plan:"agency",cycle:"monthly",amount:799000,status:"paid",method:"QRIS",date:"2025-04-30"},
    {id:"ORD-2025-003",customer:"Budi Santoso",plan:"pro",cycle:"monthly",amount:299000,status:"pending",method:"—",date:"2025-05-14"},
    {id:"ORD-2025-004",customer:"Sari Media",plan:"starter",cycle:"yearly",amount:1490000,status:"paid",method:"Transfer Bank",date:"2025-04-28"},
    {id:"ORD-2025-005",customer:"Portal Daerah",plan:"agency",cycle:"monthly",amount:799000,status:"failed",method:"Kartu Kredit",date:"2025-05-13"},
  ],
  tickets: [
    {id:1,customer:"Hendra Media",subject:"Gateway Fonnte tidak bisa konek",status:"open",priority:"high",created:"2h ago"},
    {id:2,customer:"Portal Viral ID",subject:"Cara import subscriber CSV",status:"open",priority:"normal",created:"5h ago"},
    {id:3,customer:"News Flash Media",subject:"Error saat activate license",status:"in_progress",priority:"high",created:"1d ago"},
    {id:4,customer:"Maya Digital",subject:"Request upgrade ke Agency",status:"resolved",priority:"normal",created:"2d ago"},
  ],
  daily_signups: [
    {d:"10 Mei",v:8},{d:"11 Mei",v:12},{d:"12 Mei",v:7},{d:"13 Mei",v:15},
    {d:"14 Mei",v:11},{d:"15 Mei",v:18},{d:"16 Mei",v:14},
  ],
};

const PLANS = {
  starter:    {name:"Starter",    color:"#378ADD", badge:"bg-blue-100 text-blue-700"},
  pro:        {name:"Pro",        color:"#7F77DD", badge:"bg-purple-100 text-purple-700"},
  agency:     {name:"Agency",     color:"#1D9E75", badge:"bg-green-100 text-green-700"},
  enterprise: {name:"Enterprise", color:"#D85A30", badge:"bg-orange-100 text-orange-700"},
};
const STATUS_COLORS = {
  active:"bg-green-100 text-green-700", expiring:"bg-yellow-100 text-yellow-700",
  suspended:"bg-red-100 text-red-700",  pending:"bg-gray-100 text-gray-600",
  paid:"bg-green-100 text-green-700",   failed:"bg-red-100 text-red-700",
  open:"bg-red-100 text-red-700",       in_progress:"bg-yellow-100 text-yellow-700",
  resolved:"bg-green-100 text-green-700",
};

function fmt(n) { if(n>=1000000000) return "Rp"+(n/1000000000).toFixed(1)+"M"; if(n>=1000000) return "Rp"+(n/1000000).toFixed(1)+"jt"; if(n>=1000) return (n/1000).toFixed(0)+"K"; return n?.toLocaleString("id-ID") || 0; }
function fmtRp(n) { return "Rp "+n?.toLocaleString("id-ID"); }
function fmtNum(n) { return n?.toLocaleString("id-ID") || 0; }

// ─── Components ───────────────────────────────────────────────────────────────
function Badge({status, children}) {
  return <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium ${STATUS_COLORS[status]||"bg-gray-100 text-gray-600"}`}>{children}</span>;
}
function PlanBadge({plan}) {
  const p = PLANS[plan]||{name:plan,badge:"bg-gray-100 text-gray-600"};
  return <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ${p.badge}`}>{p.name}</span>;
}
function Card({title, subtitle, children, action, className=""}) {
  return (
    <div className={`bg-white border border-gray-200 rounded-xl shadow-sm ${className}`}>
      {title && <div className="flex items-center justify-between px-5 py-4 border-b border-gray-100">
        <div><div className="font-semibold text-gray-800 text-sm">{title}</div>
        {subtitle && <div className="text-xs text-gray-500 mt-0.5">{subtitle}</div>}</div>
        {action}
      </div>}
      <div className="p-5">{children}</div>
    </div>
  );
}
function StatCard({icon:Icon, label, value, sub, color="blue", trend}) {
  const colors = {blue:"bg-blue-50 text-blue-600",green:"bg-green-50 text-green-600",purple:"bg-purple-50 text-purple-600",orange:"bg-orange-50 text-orange-600",red:"bg-red-50 text-red-600",teal:"bg-teal-50 text-teal-600"};
  return (
    <div className="bg-white border border-gray-200 rounded-xl shadow-sm p-5">
      <div className="flex items-start justify-between">
        <div><div className="text-xs text-gray-500 mb-1">{label}</div>
        <div className="text-2xl font-bold text-gray-900 leading-tight">{value}</div>
        {sub && <div className="text-xs text-gray-400 mt-1">{sub}</div>}</div>
        <div className={`w-10 h-10 rounded-lg flex items-center justify-center ${colors[color]}`}><Icon size={18}/></div>
      </div>
      {trend && <div className="mt-3 text-xs text-green-600 font-medium">{trend}</div>}
    </div>
  );
}

// ─── Pages ────────────────────────────────────────────────────────────────────
function Dashboard() {
  const s = MOCK.stats;
  return (
    <div className="space-y-6">
      {/* Alert bar */}
      <div className="bg-yellow-50 border border-yellow-200 rounded-lg px-4 py-3 flex items-center gap-3 text-sm">
        <AlertTriangle size={16} className="text-yellow-600 shrink-0"/>
        <span className="text-yellow-800"><b>{s.pending_orders} pesanan</b> menunggu verifikasi manual · <b>{s.open_tickets} tiket</b> belum dibalas · <b>3 lisensi</b> expire dalam 7 hari</span>
        <button className="ml-auto text-yellow-600 hover:text-yellow-800 text-xs font-medium whitespace-nowrap">Lihat semua →</button>
      </div>

      {/* Stats grid */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard icon={Users}      label="Total Pelanggan"    value={fmtNum(s.total_customers)} sub="↑ 48 bulan ini" color="blue"   trend="↑ 3.9% dari bulan lalu"/>
        <StatCard icon={Key}        label="Lisensi Aktif"      value={fmtNum(s.active_licenses)} sub={`${Math.round(s.active_licenses/s.total_customers*100)}% dari total`} color="green" trend="93.1% retention rate"/>
        <StatCard icon={Users}      label="Total Subscriber WA" value={fmt(s.total_subscribers)} sub="↑ 120K minggu ini" color="purple"/>
        <StatCard icon={DollarSign} label="MRR"                value={fmtRp(s.mrr)} sub="Monthly Recurring Revenue" color="teal" trend="↑ Rp8.6jt dari bulan lalu"/>
      </div>
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard icon={Send}       label="Pesan Terkirim"      value={fmt(s.total_sent)} sub="All time" color="blue"/>
        <StatCard icon={CreditCard} label="ARR"                 value={fmt(s.arr)} color="green"/>
        <StatCard icon={AlertTriangle} label="Pesanan Pending"  value={s.pending_orders} sub="Butuh verifikasi" color="orange"/>
        <StatCard icon={Activity}   label="Tiket Terbuka"       value={s.open_tickets} color="red"/>
      </div>

      {/* Charts */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <Card title="Trend Revenue (6 Bulan)" className="lg:col-span-2">
          <ResponsiveContainer width="100%" height={200}>
            <AreaChart data={MOCK.revenue_trend}>
              <defs><linearGradient id="rv" x1="0" y1="0" x2="0" y2="1"><stop offset="5%" stopColor="#1D9E75" stopOpacity={0.15}/><stop offset="95%" stopColor="#1D9E75" stopOpacity={0}/></linearGradient></defs>
              <CartesianGrid strokeDasharray="3 3" stroke="#f0f0f0"/>
              <XAxis dataKey="m" tick={{fontSize:11}}/>
              <YAxis tick={{fontSize:11}} tickFormatter={v=>"Rp"+(v/1000000).toFixed(0)+"jt"}/>
              <Tooltip formatter={v=>fmtRp(v)} labelStyle={{fontSize:12}}/>
              <Area type="monotone" dataKey="v" stroke="#1D9E75" fill="url(#rv)" strokeWidth={2.5}/>
            </AreaChart>
          </ResponsiveContainer>
        </Card>
        <Card title="Distribusi Plan">
          <ResponsiveContainer width="100%" height={180}>
            <PieChart><Pie data={MOCK.plan_dist} dataKey="v" nameKey="name" cx="50%" cy="50%" innerRadius={50} outerRadius={80}>
              {MOCK.plan_dist.map((e,i)=><Cell key={i} fill={e.color}/>)}
            </Pie><Tooltip/></PieChart>
          </ResponsiveContainer>
          <div className="flex flex-wrap gap-2 mt-2">
            {MOCK.plan_dist.map(p=>(
              <span key={p.name} className="flex items-center gap-1.5 text-xs text-gray-600">
                <span className="w-2.5 h-2.5 rounded-sm inline-block" style={{background:p.color}}/>
                {p.name} ({fmtNum(p.v)})
              </span>
            ))}
          </div>
        </Card>
      </div>

      {/* Recent + Signups */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <Card title="Pesanan Terbaru" action={<button className="text-xs text-blue-600 hover:underline">Lihat semua</button>}>
          <div className="space-y-3">
            {MOCK.orders.slice(0,5).map(o=>(
              <div key={o.id} className="flex items-center justify-between text-sm">
                <div><div className="font-medium text-gray-800 text-xs">{o.id}</div><div className="text-xs text-gray-500">{o.customer}</div></div>
                <PlanBadge plan={o.plan}/>
                <div className="text-right"><div className="font-semibold text-xs">{fmtRp(o.amount)}</div><Badge status={o.status}>{o.status}</Badge></div>
              </div>
            ))}
          </div>
        </Card>
        <Card title="Pendaftaran Harian (7 Hari)">
          <ResponsiveContainer width="100%" height={160}>
            <BarChart data={MOCK.daily_signups}>
              <CartesianGrid strokeDasharray="3 3" stroke="#f0f0f0"/>
              <XAxis dataKey="d" tick={{fontSize:10}}/>
              <YAxis tick={{fontSize:10}}/>
              <Tooltip/>
              <Bar dataKey="v" fill="#378ADD" radius={[4,4,0,0]} name="Pendaftaran"/>
            </BarChart>
          </ResponsiveContainer>
        </Card>
      </div>

      {/* Tickets */}
      <Card title="Tiket Support Terbaru" action={<button className="text-xs text-blue-600 hover:underline">Lihat semua</button>}>
        <div className="divide-y divide-gray-100">
          {MOCK.tickets.map(t=>(
            <div key={t.id} className="flex items-center gap-4 py-3">
              <div className={`w-1.5 h-1.5 rounded-full shrink-0 ${t.priority==="high"?"bg-red-500":"bg-gray-400"}`}/>
              <div className="flex-1 min-w-0">
                <div className="text-sm font-medium text-gray-800 truncate">{t.subject}</div>
                <div className="text-xs text-gray-500">{t.customer} · {t.created}</div>
              </div>
              <Badge status={t.status}>{t.status.replace("_"," ")}</Badge>
              <button className="text-xs text-blue-600 hover:underline shrink-0">Balas</button>
            </div>
          ))}
        </div>
      </Card>
    </div>
  );
}

function Customers({setPage, setSelectedCustomer}) {
  const [search, setSearch] = useState("");
  const [filter, setFilter] = useState("all");
  const filtered = MOCK.customers.filter(c=>{
    const matchSearch = c.name.toLowerCase().includes(search.toLowerCase()) || c.email.toLowerCase().includes(search.toLowerCase());
    const matchFilter = filter==="all" || c.status===filter || c.plan===filter;
    return matchSearch && matchFilter;
  });
  return (
    <div className="space-y-5">
      <div className="flex items-center justify-between">
        <div><h2 className="text-lg font-semibold text-gray-900">Manajemen Pelanggan</h2><p className="text-sm text-gray-500">{fmtNum(MOCK.stats.total_customers)} pelanggan terdaftar</p></div>
        <button className="flex items-center gap-2 bg-green-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-green-700"><Plus size={15}/>Tambah Manual</button>
      </div>
      <div className="flex gap-3 flex-wrap">
        <div className="relative flex-1 min-w-48">
          <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"/>
          <input className="w-full pl-9 pr-4 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-400" placeholder="Cari nama, email, domain..." value={search} onChange={e=>setSearch(e.target.value)}/>
        </div>
        {["all","active","expiring","suspended","starter","pro","agency","enterprise"].map(f=>(
          <button key={f} onClick={()=>setFilter(f)} className={`px-3 py-1.5 rounded-lg text-xs font-medium border ${filter===f?"bg-gray-900 text-white border-gray-900":"bg-white text-gray-600 border-gray-200 hover:bg-gray-50"}`}>
            {f.charAt(0).toUpperCase()+f.slice(1)}
          </button>
        ))}
      </div>
      <Card>
        <div className="overflow-x-auto -mx-5">
          <table className="w-full text-sm">
            <thead><tr className="border-b border-gray-100">{["Pelanggan","Domain","Plan","Subscriber","Terkirim","MRR","Status","Expired","Aksi"].map(h=>(
              <th key={h} className="text-left px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">{h}</th>
            ))}</tr></thead>
            <tbody className="divide-y divide-gray-50">
            {filtered.map(c=>(
              <tr key={c.id} className="hover:bg-gray-50 transition-colors">
                <td className="px-5 py-3">
                  <div className="font-medium text-gray-900 text-sm">{c.name}</div>
                  <div className="text-xs text-gray-400">{c.email}</div>
                </td>
                <td className="px-5 py-3 text-xs font-mono text-gray-600">{c.domain}</td>
                <td className="px-5 py-3"><PlanBadge plan={c.plan}/></td>
                <td className="px-5 py-3 text-sm text-gray-700">{fmtNum(c.subs)}</td>
                <td className="px-5 py-3 text-sm text-gray-700">{fmt(c.sent)}</td>
                <td className="px-5 py-3 text-sm font-semibold text-green-700">{fmtRp(c.mrr)}</td>
                <td className="px-5 py-3"><Badge status={c.status}>{c.status}</Badge></td>
                <td className="px-5 py-3 text-xs text-gray-500">{c.expires}</td>
                <td className="px-5 py-3">
                  <div className="flex gap-2">
                    <button onClick={()=>{setSelectedCustomer(c);setPage("customer-detail");}} className="text-xs text-blue-600 hover:underline font-medium">Detail</button>
                    {c.status==="active" ? <button className="text-xs text-red-500 hover:underline">Suspend</button> : <button className="text-xs text-green-600 hover:underline">Aktifkan</button>}
                  </div>
                </td>
              </tr>
            ))}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  );
}

function CustomerDetail({customer, goBack}) {
  if (!customer) return <div className="text-center py-20 text-gray-400">Pilih pelanggan</div>;
  const [tab, setTab] = useState("overview");
  return (
    <div className="space-y-5">
      <div className="flex items-center gap-3">
        <button onClick={goBack} className="text-sm text-gray-500 hover:text-gray-800 flex items-center gap-1">← Kembali</button>
        <ChevronRight size={14} className="text-gray-400"/>
        <span className="text-sm font-medium text-gray-800">{customer.name}</span>
      </div>
      <div className="bg-white border border-gray-200 rounded-xl p-5 flex items-start gap-5">
        <div className="w-16 h-16 rounded-full bg-gradient-to-br from-blue-500 to-purple-500 flex items-center justify-center text-white text-2xl font-bold">{customer.name[0]}</div>
        <div className="flex-1">
          <div className="flex items-center gap-3 flex-wrap">
            <h2 className="text-xl font-bold text-gray-900">{customer.name}</h2>
            <PlanBadge plan={customer.plan}/>
            <Badge status={customer.status}>{customer.status}</Badge>
          </div>
          <div className="text-sm text-gray-500 mt-1">{customer.email} · {customer.domain}</div>
          <div className="flex gap-6 mt-4 text-sm">
            <div><div className="text-gray-400 text-xs">Subscriber</div><div className="font-bold text-gray-800">{fmtNum(customer.subs)}</div></div>
            <div><div className="text-gray-400 text-xs">Terkirim</div><div className="font-bold text-gray-800">{fmt(customer.sent)}</div></div>
            <div><div className="text-gray-400 text-xs">MRR</div><div className="font-bold text-green-700">{fmtRp(customer.mrr)}</div></div>
            <div><div className="text-gray-400 text-xs">Expire</div><div className="font-bold text-gray-800">{customer.expires}</div></div>
          </div>
        </div>
        <div className="flex gap-2 flex-wrap">
          <button className="flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white rounded-lg text-xs font-medium hover:bg-green-700"><Send size={12}/>Kirim Notif WA</button>
          <button className="flex items-center gap-1.5 px-3 py-1.5 border border-gray-200 text-gray-600 rounded-lg text-xs hover:bg-gray-50"><RefreshCw size={12}/>Reset License</button>
          <button className="flex items-center gap-1.5 px-3 py-1.5 border border-red-200 text-red-600 rounded-lg text-xs hover:bg-red-50"><Ban size={12}/>Suspend</button>
        </div>
      </div>
      <div className="flex gap-2 border-b border-gray-200">
        {["overview","licenses","orders","tickets"].map(t=>(
          <button key={t} onClick={()=>setTab(t)} className={`px-4 py-2.5 text-sm font-medium border-b-2 transition-colors ${tab===t?"border-green-500 text-green-700":"border-transparent text-gray-500 hover:text-gray-800"}`}>
            {t.charAt(0).toUpperCase()+t.slice(1)}
          </button>
        ))}
      </div>
      {tab==="overview" && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
          <Card title="Info Akun">
            <div className="space-y-3 text-sm">
              {[["Email",customer.email],["Domain",customer.domain],["Plan",customer.plan],["Status",customer.status],["Expire",customer.expires]].map(([k,v])=>(
                <div key={k} className="flex justify-between"><span className="text-gray-500">{k}</span><span className="font-medium text-gray-800">{v}</span></div>
              ))}
            </div>
          </Card>
          <Card title="Statistik Usage">
            <div className="grid grid-cols-2 gap-3">
              {[["Subscriber",fmtNum(customer.subs),"text-blue-700"],["Terkirim",fmt(customer.sent),"text-green-700"],["MRR",fmtRp(customer.mrr),"text-purple-700"],["CTR","14.2%","text-orange-700"]].map(([l,v,c])=>(
                <div key={l} className="bg-gray-50 rounded-lg p-3"><div className="text-xs text-gray-500">{l}</div><div className={`text-lg font-bold ${c}`}>{v}</div></div>
              ))}
            </div>
          </Card>
        </div>
      )}
      {tab==="orders" && (
        <Card title="Riwayat Pesanan">
          <div className="space-y-3">
            {MOCK.orders.slice(0,3).map(o=>(
              <div key={o.id} className="flex items-center justify-between text-sm border border-gray-100 rounded-lg p-3">
                <div><div className="font-medium text-xs">{o.id}</div><div className="text-xs text-gray-500">{o.date} · {o.method}</div></div>
                <PlanBadge plan={o.plan}/>
                <div className="text-right"><div className="font-semibold">{fmtRp(o.amount)}</div><Badge status={o.status}>{o.status}</Badge></div>
              </div>
            ))}
          </div>
        </Card>
      )}
    </div>
  );
}

function Licenses() {
  return (
    <div className="space-y-5">
      <div className="flex items-center justify-between">
        <div><h2 className="text-lg font-semibold">Manajemen Lisensi</h2><p className="text-sm text-gray-500">Generate, kelola, dan monitor semua lisensi</p></div>
        <button className="flex items-center gap-2 bg-green-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-green-700"><Plus size={15}/>Generate Lisensi</button>
      </div>
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {[["Aktif","1,097","text-green-700","bg-green-50"],["Expired","124","text-red-700","bg-red-50"],["Pending","47","text-yellow-700","bg-yellow-50"],["Suspended","16","text-gray-700","bg-gray-100"]].map(([l,v,tc,bg])=>(
          <div key={l} className={`${bg} rounded-xl p-4`}><div className="text-xs text-gray-500 mb-1">{l}</div><div className={`text-2xl font-bold ${tc}`}>{v}</div></div>
        ))}
      </div>
      <Card>
        <div className="overflow-x-auto -mx-5">
          <table className="w-full text-sm">
            <thead><tr className="border-b border-gray-100">{["License Key","Pelanggan","Plan","Domain","Status","Expire","Aktivasi","Aksi"].map(h=>(
              <th key={h} className="text-left px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">{h}</th>
            ))}</tr></thead>
            <tbody className="divide-y divide-gray-50">
            {MOCK.customers.map(c=>(
              <tr key={c.id} className="hover:bg-gray-50">
                <td className="px-5 py-3 font-mono text-xs text-gray-700">TW-{c.plan.slice(0,3).toUpperCase()}-{Math.random().toString(36).slice(2,6).toUpperCase()}-{Math.random().toString(36).slice(2,6).toUpperCase()}</td>
                <td className="px-5 py-3"><div className="text-sm font-medium text-gray-800">{c.name}</div><div className="text-xs text-gray-400">{c.email}</div></td>
                <td className="px-5 py-3"><PlanBadge plan={c.plan}/></td>
                <td className="px-5 py-3 text-xs font-mono text-gray-600">{c.domain}</td>
                <td className="px-5 py-3"><Badge status={c.status}>{c.status}</Badge></td>
                <td className="px-5 py-3 text-xs text-gray-500">{c.expires}</td>
                <td className="px-5 py-3 text-xs text-gray-500">1 domain</td>
                <td className="px-5 py-3">
                  <div className="flex gap-2">
                    <button className="text-xs text-blue-600 hover:underline">Extend</button>
                    <button className="text-xs text-red-500 hover:underline">Revoke</button>
                  </div>
                </td>
              </tr>
            ))}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  );
}

function Orders() {
  return (
    <div className="space-y-5">
      <div className="flex items-center justify-between">
        <div><h2 className="text-lg font-semibold">Pesanan & Pembayaran</h2><p className="text-sm text-gray-500">Semua transaksi via Duitku Payment Gateway</p></div>
        <div className="flex gap-2">
          <button className="flex items-center gap-2 border border-gray-200 bg-white text-gray-600 px-4 py-2 rounded-lg text-sm hover:bg-gray-50"><Download size={14}/>Export</button>
        </div>
      </div>
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {[["Lunas","342","Bulan ini","text-green-700","bg-green-50"],["Pending","14","Butuh aksi","text-yellow-700","bg-yellow-50"],["Gagal","3","Butuh follow-up","text-red-700","bg-red-50"],["Total Revenue","Rp187.6jt","Bulan ini","text-blue-700","bg-blue-50"]].map(([l,v,s,tc,bg])=>(
          <div key={l} className={`${bg} rounded-xl p-4`}><div className="text-xs text-gray-500 mb-0.5">{l}</div><div className={`text-xl font-bold ${tc}`}>{v}</div><div className="text-xs text-gray-400 mt-0.5">{s}</div></div>
        ))}
      </div>
      <Card>
        <div className="overflow-x-auto -mx-5">
          <table className="w-full text-sm">
            <thead><tr className="border-b border-gray-100">{["Order ID","Pelanggan","Plan","Siklus","Jumlah","Metode","Status","Tanggal","Aksi"].map(h=>(
              <th key={h} className="text-left px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">{h}</th>
            ))}</tr></thead>
            <tbody className="divide-y divide-gray-50">
            {MOCK.orders.map(o=>(
              <tr key={o.id} className="hover:bg-gray-50">
                <td className="px-5 py-3 font-mono text-xs font-semibold text-gray-700">{o.id}</td>
                <td className="px-5 py-3 text-sm text-gray-800">{o.customer}</td>
                <td className="px-5 py-3"><PlanBadge plan={o.plan}/></td>
                <td className="px-5 py-3 text-xs text-gray-600">{o.cycle}</td>
                <td className="px-5 py-3 font-semibold text-gray-800 text-sm">{fmtRp(o.amount)}</td>
                <td className="px-5 py-3 text-xs text-gray-600">{o.method||"—"}</td>
                <td className="px-5 py-3"><Badge status={o.status}>{o.status}</Badge></td>
                <td className="px-5 py-3 text-xs text-gray-500">{o.date}</td>
                <td className="px-5 py-3">
                  <div className="flex gap-2">
                    {o.status==="pending" && <button className="text-xs text-green-600 hover:underline font-medium">✓ Konfirmasi</button>}
                    <button className="text-xs text-blue-600 hover:underline">Invoice</button>
                  </div>
                </td>
              </tr>
            ))}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  );
}

function Plans() {
  const [prices] = useState({starter:{m:149000,y:1490000,l:2990000},pro:{m:299000,y:2990000,l:5990000},agency:{m:799000,y:7990000,l:14990000},enterprise:{m:1999000,y:19990000,l:39990000}});
  return (
    <div className="space-y-5">
      <div><h2 className="text-lg font-semibold">Konfigurasi Plan & Harga</h2><p className="text-sm text-gray-500">Kelola paket, harga, dan fitur yang tersedia</p></div>
      <div className="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-4 gap-5">
        {Object.entries(prices).map(([slug,price])=>{
          const plan = PLANS[slug];
          const counts = MOCK.plan_dist.find(p=>p.name.toLowerCase()===slug);
          return (
            <div key={slug} className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
              <div className="flex items-center justify-between mb-4">
                <div className="font-bold text-gray-900">{plan.name}</div>
                <span className={`text-xs font-semibold px-2 py-1 rounded-full ${plan.badge}`}>{fmtNum(counts?.v||0)} pelanggan</span>
              </div>
              <div className="space-y-3">
                {[["Bulanan",price.m],["Tahunan",price.y],["Lifetime",price.l]].map(([l,v])=>(
                  <div key={l} className="flex items-center justify-between">
                    <span className="text-xs text-gray-500">{l}</span>
                    <div className="flex items-center gap-2">
                      <span className="text-sm font-semibold text-gray-800">{fmtRp(v)}</span>
                      <button className="text-xs text-blue-500 hover:underline">Edit</button>
                    </div>
                  </div>
                ))}
              </div>
              <div className="mt-4 pt-4 border-t border-gray-100 space-y-1.5 text-xs text-gray-600">
                <div className="flex justify-between"><span>Max Subscriber</span><span className="font-medium">{slug==="starter"?"5.000":slug==="pro"?"50.000":slug==="agency"?"500.000":"∞"}</span></div>
                <div className="flex justify-between"><span>AI Caption</span><span>{slug==="starter"?"✗":"✓"}</span></div>
                <div className="flex justify-between"><span>White Label</span><span>{slug==="agency"||slug==="enterprise"?"✓":"✗"}</span></div>
              </div>
              <button className="w-full mt-4 py-2 text-xs font-medium border border-gray-200 rounded-lg text-gray-600 hover:bg-gray-50">Edit Fitur</button>
            </div>
          );
        })}
      </div>
    </div>
  );
}

function Settings_() {
  const [whatsapp, setWhatsapp] = useState({token:"sk-fonnte-xxxx",phone:"6281234567890"});
  const [duitku, setDuitku] = useState({merchant:"Dxxxxxxxx",key:"SK-xxxx"});
  return (
    <div className="space-y-5">
      <div><h2 className="text-lg font-semibold">Pengaturan Platform</h2></div>
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <Card title="🔌 Duitku Payment Gateway" subtitle="Konfigurasi pembayaran otomatis">
          <div className="space-y-4">
            <div><label className="text-xs font-medium text-gray-600 mb-1 block">Merchant Code</label><input className="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" value={duitku.merchant} onChange={e=>setDuitku({...duitku,merchant:e.target.value})}/></div>
            <div><label className="text-xs font-medium text-gray-600 mb-1 block">API Key</label><input type="password" className="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" value={duitku.key} onChange={e=>setDuitku({...duitku,key:e.target.value})}/></div>
            <div className="bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs text-blue-700">
              <b>Webhook URL:</b> <code className="ml-1">https://api.trustora.io/v2/payment/duitku/webhook</code>
            </div>
            <button className="w-full bg-green-600 text-white py-2 rounded-lg text-sm font-medium hover:bg-green-700">Simpan Konfigurasi</button>
          </div>
        </Card>
        <Card title="📱 WhatsApp Notifikasi" subtitle="Kirim notif otomatis ke pelanggan">
          <div className="space-y-4">
            <div><label className="text-xs font-medium text-gray-600 mb-1 block">Fonnte Token</label><input type="password" className="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" value={whatsapp.token} onChange={e=>setWhatsapp({...whatsapp,token:e.target.value})}/></div>
            <div><label className="text-xs font-medium text-gray-600 mb-1 block">Nomor Pengirim</label><input className="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" value={whatsapp.phone} onChange={e=>setWhatsapp({...whatsapp,phone:e.target.value})}/></div>
            <div className="space-y-2">
              <div className="text-xs font-medium text-gray-600">Template Notifikasi Aktif:</div>
              {["✅ Pembayaran berhasil + aktivasi lisensi","⚠️ Lisensi expire 7 hari sebelumnya","🔔 Selamat datang pelanggan baru","📊 Laporan bulanan usage"].map(t=>(
                <div key={t} className="flex items-center gap-2 text-xs text-gray-700"><span className="w-2 h-2 rounded-full bg-green-500"/>{t}</div>
              ))}
            </div>
            <button className="w-full bg-green-600 text-white py-2 rounded-lg text-sm font-medium hover:bg-green-700">Simpan & Test Kirim</button>
          </div>
        </Card>
      </div>
    </div>
  );
}

// ─── Main App ─────────────────────────────────────────────────────────────────
const NAV = [
  {id:"dashboard",  icon:BarChart2, label:"Dashboard"},
  {id:"customers",  icon:Users,     label:"Pelanggan"},
  {id:"licenses",   icon:Key,       label:"Lisensi"},
  {id:"orders",     icon:CreditCard,label:"Pesanan"},
  {id:"plans",      icon:Zap,       label:"Paket & Harga"},
  {id:"tickets",    icon:Activity,  label:"Tiket Support"},
  {id:"settings",   icon:Settings,  label:"Pengaturan"},
];

export default function SuperAdminDashboard() {
  const [page, setPage] = useState("dashboard");
  const [selectedCustomer, setSelectedCustomer] = useState(null);
  const [sidebarOpen, setSidebarOpen] = useState(true);
  const [notifOpen, setNotifOpen] = useState(false);

  const renderPage = () => {
    if (page==="customer-detail") return <CustomerDetail customer={selectedCustomer} goBack={()=>setPage("customers")}/>;
    if (page==="customers") return <Customers setPage={setPage} setSelectedCustomer={setSelectedCustomer}/>;
    if (page==="licenses") return <Licenses/>;
    if (page==="orders")   return <Orders/>;
    if (page==="plans")    return <Plans/>;
    if (page==="settings") return <Settings_/>;
    if (page==="tickets")  return (
      <div className="space-y-5">
        <div><h2 className="text-lg font-semibold">Tiket Support</h2></div>
        <Card>
          <div className="divide-y divide-gray-100">
            {MOCK.tickets.map(t=>(
              <div key={t.id} className="py-4 flex items-start gap-4">
                <div className={`w-2 h-2 rounded-full mt-2 shrink-0 ${t.priority==="high"?"bg-red-500":"bg-gray-400"}`}/>
                <div className="flex-1">
                  <div className="flex items-center gap-2 flex-wrap">
                    <div className="font-medium text-gray-800">{t.subject}</div>
                    <Badge status={t.status}>{t.status.replace("_"," ")}</Badge>
                    {t.priority==="high" && <span className="text-xs text-red-600 font-medium">⚡ High Priority</span>}
                  </div>
                  <div className="text-sm text-gray-500 mt-1">{t.customer} · {t.created}</div>
                  <textarea placeholder="Tulis balasan..." className="w-full mt-3 border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400 resize-none" rows={2}/>
                  <button className="mt-2 bg-green-600 text-white px-4 py-1.5 rounded-lg text-xs font-medium hover:bg-green-700">Kirim Balasan</button>
                </div>
              </div>
            ))}
          </div>
        </Card>
      </div>
    );
    return <Dashboard/>;
  };

  return (
    <div className="flex h-screen bg-gray-50 font-sans text-gray-900">
      {/* Sidebar */}
      <aside className={`${sidebarOpen?"w-56":"w-16"} bg-gray-900 flex flex-col transition-all duration-200 shrink-0`}>
        <div className="flex items-center gap-3 px-4 py-4 border-b border-gray-800">
          <div className="w-8 h-8 bg-green-500 rounded-lg flex items-center justify-center text-white font-bold text-sm shrink-0">T</div>
          {sidebarOpen && <div><div className="text-white font-semibold text-sm leading-tight">Trustora</div><div className="text-gray-400 text-xs">Super Admin</div></div>}
        </div>
        <nav className="flex-1 py-4 space-y-0.5 px-2">
          {NAV.map(n=>(
            <button key={n.id} onClick={()=>setPage(n.id)} className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors ${page===n.id?"bg-green-600 text-white":"text-gray-400 hover:bg-gray-800 hover:text-white"}`}>
              <n.icon size={16} className="shrink-0"/>
              {sidebarOpen && <span>{n.label}</span>}
            </button>
          ))}
        </nav>
        <div className="p-2 border-t border-gray-800">
          <button onClick={()=>setSidebarOpen(!sidebarOpen)} className="w-full flex items-center justify-center py-2 text-gray-400 hover:text-white text-xs">
            {sidebarOpen?"◀ Collapse":"▶"}
          </button>
        </div>
      </aside>

      {/* Main */}
      <div className="flex-1 flex flex-col min-w-0">
        {/* Topbar */}
        <header className="bg-white border-b border-gray-200 px-6 py-3 flex items-center gap-4">
          <div className="flex-1 text-sm font-medium text-gray-700">
            {page==="customer-detail" && selectedCustomer ? selectedCustomer.name : NAV.find(n=>n.id===page)?.label||"Dashboard"}
          </div>
          <div className="flex items-center gap-3">
            <div className="relative">
              <button onClick={()=>setNotifOpen(!notifOpen)} className="relative w-9 h-9 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500">
                <Bell size={18}/><span className="absolute top-1 right-1 w-2 h-2 bg-red-500 rounded-full"/>
              </button>
              {notifOpen && (
                <div className="absolute right-0 top-11 w-80 bg-white border border-gray-200 rounded-xl shadow-xl z-50 p-4">
                  <div className="font-semibold text-sm mb-3">Notifikasi</div>
                  {[["Pembayaran baru dari Hendra Media","2m ago","green"],["Lisensi newsflash.id expire besok","1h ago","yellow"],["Tiket baru: Gateway error","3h ago","red"]].map(([t,d,c])=>(
                    <div key={t} className="flex gap-3 py-2.5 border-b border-gray-50 last:border-0">
                      <div className={`w-2 h-2 rounded-full mt-1.5 shrink-0 bg-${c}-500`}/>
                      <div><div className="text-xs font-medium text-gray-800">{t}</div><div className="text-xs text-gray-400">{d}</div></div>
                    </div>
                  ))}
                </div>
              )}
            </div>
            <div className="flex items-center gap-2 text-sm">
              <div className="w-8 h-8 rounded-full bg-gradient-to-br from-green-500 to-teal-500 flex items-center justify-center text-white font-bold text-xs">SA</div>
              {sidebarOpen && <span className="text-gray-700 font-medium hidden sm:block">Super Admin</span>}
            </div>
          </div>
        </header>
        {/* Content */}
        <main className="flex-1 overflow-auto p-6">{renderPage()}</main>
      </div>
    </div>
  );
}
