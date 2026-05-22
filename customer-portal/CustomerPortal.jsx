import { useState, useEffect } from "react";
import { LineChart, Line, AreaChart, Area, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, BarChart, Bar, PieChart, Pie, Cell } from "recharts";
import { Key, CreditCard, BarChart2, Settings, LogOut, Bell, Shield, Download, RefreshCw, CheckCircle, AlertTriangle, Clock, ExternalLink, Copy, Eye, EyeOff, ChevronRight, Zap, Users, Send, TrendingUp, Globe, MessageSquare, Plus, Lock, Mail, Phone, Building, User, ArrowRight, Star } from "lucide-react";

// ─── Mock Data ────────────────────────────────────────────────────────────────
const MOCK_USER = {
  id: 1, name: "Budi Santoso", email: "budi@mediaportal.id",
  phone: "6281234567890", company: "PT Media Portal Indonesia",
  website: "mediaportal.id", avatar: null, plan: "pro",
  joined: "2024-11-15",
};
const MOCK_LICENSE = {
  key: "TW-PRO-8F2A-K9PQ", plan: "pro", status: "active",
  starts: "2025-01-15", expires: "2025-07-15", days_left: 60,
  max_subscribers: 50000, current_subscribers: 12847,
  max_blast: 999999, blast_used: 284000, blast_remaining: 715000,
  domains: ["mediaportal.id"], max_domains: 3,
  has_ai: true, has_analytics: true,
};
const MOCK_STATS = {
  total_subscribers: 12847, sent_month: 84200, ctr: 14.2,
  click_month: 11956, new_subs_week: 342, unsub_rate: 0.8,
};
const MOCK_TREND = [
  {d:"10 Mei",subs:12100,sent:11200},{d:"11 Mei",subs:12280,sent:12800},
  {d:"12 Mei",subs:12410,sent:9600},{d:"13 Mei",subs:12580,sent:14100},
  {d:"14 Mei",subs:12700,sent:13200},{d:"15 Mei",subs:12847,sent:15400},
];
const MOCK_CAMPAIGNS = [
  {id:1,name:"Breaking: Gempa NTB",sent:12847,clicks:3981,ctr:"31.0%",status:"completed",date:"15 Mei 09:14"},
  {id:2,name:"Tech Digest Minggu Ini",sent:12847,clicks:2184,ctr:"17.0%",status:"completed",date:"12 Mei 08:00"},
  {id:3,name:"Promo Weekend Special",sent:12200,clicks:1952,ctr:"16.0%",status:"completed",date:"10 Mei 07:30"},
  {id:4,name:"Flash News Update",sent:0,clicks:0,ctr:"—",status:"queued",date:"16 Mei 08:00"},
];
const MOCK_INVOICES = [
  {id:"INV-2025-006",plan:"Pro",cycle:"Monthly",amount:299000,status:"paid",date:"2025-05-01",method:"QRIS"},
  {id:"INV-2025-005",plan:"Pro",cycle:"Monthly",amount:299000,status:"paid",date:"2025-04-01",method:"Virtual Account"},
  {id:"INV-2025-004",plan:"Pro",cycle:"Monthly",amount:299000,status:"paid",date:"2025-03-01",method:"Transfer Bank"},
];
const MOCK_TICKETS = [
  {id:1,subject:"Cara integrasi dengan Fonnte",status:"resolved",date:"10 Mei",reply:"Silahkan ikuti panduan di dokumentasi..."},
  {id:2,subject:"Request fitur scheduled blast",status:"open",date:"14 Mei",reply:null},
];
const PLANS = [
  {slug:"starter",name:"Starter",price_m:149000,price_y:1490000,color:"#378ADD",subs:"5.000",blast:"50K/bulan",features:["1 website","Basic analytics","5 gateway support","Email support"],popular:false},
  {slug:"pro",name:"Pro",price_m:299000,price_y:2990000,color:"#7F77DD",subs:"50.000",blast:"Unlimited",features:["3 website","Full analytics","AI Caption generator","All gateways","Priority support"],popular:true},
  {slug:"agency",name:"Agency",price_m:799000,price_y:7990000,color:"#1D9E75",subs:"500.000",blast:"Unlimited",features:["10 website","White label","Reseller system","Sub-license","Dedicated support"],popular:false},
  {slug:"enterprise",name:"Enterprise",price_m:1999000,price_y:19990000,color:"#D85A30",subs:"Unlimited",blast:"Unlimited",features:["Unlimited website","Custom AI model","Dedicated server","SLA 99.9%","24/7 hotline"],popular:false},
];

// ─── Helpers ──────────────────────────────────────────────────────────────────
const fmtRp = n => "Rp " + n?.toLocaleString("id-ID");
const fmtNum = n => n?.toLocaleString("id-ID") || "0";
const pct = (a, b) => b > 0 ? Math.round((a / b) * 100) : 0;

// ─── Auth Pages ───────────────────────────────────────────────────────────────
function LoginPage({ onLogin, goRegister }) {
  const [form, setForm] = useState({ email: "", password: "" });
  const [loading, setLoading] = useState(false);
  const [showPw, setShowPw] = useState(false);
  const [error, setError] = useState("");

  const handleLogin = async (e) => {
    e.preventDefault();
    setError("");
    if (!form.email || !form.password) { setError("Email dan password wajib diisi."); return; }
    setLoading(true);
    await new Promise(r => setTimeout(r, 900));
    setLoading(false);
    if (form.password.length < 4) { setError("Email atau password salah."); return; }
    onLogin(MOCK_USER);
  };

  return (
    <div className="min-h-screen bg-gradient-to-br from-gray-900 via-gray-800 to-gray-900 flex items-center justify-center p-4">
      <div className="w-full max-w-md">
        {/* Logo */}
        <div className="text-center mb-8">
          <div className="inline-flex items-center justify-center w-16 h-16 bg-green-500 rounded-2xl shadow-lg mb-4">
            <span className="text-white text-3xl font-black">T</span>
          </div>
          <h1 className="text-2xl font-bold text-white">Trustora Portal</h1>
          <p className="text-gray-400 text-sm mt-1">Masuk ke akun pelanggan Anda</p>
        </div>

        <div className="bg-white rounded-2xl shadow-2xl p-8">
          <form onSubmit={handleLogin} className="space-y-5">
            {error && (
              <div className="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                <AlertTriangle size={15} className="shrink-0"/> {error}
              </div>
            )}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1.5">Email</label>
              <div className="relative">
                <Mail size={16} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400"/>
                <input type="email" value={form.email} onChange={e => setForm({...form, email: e.target.value})}
                  className="w-full pl-10 pr-4 py-3 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-400 focus:border-transparent"
                  placeholder="email@domain.com" autoComplete="email"/>
              </div>
            </div>
            <div>
              <div className="flex justify-between mb-1.5">
                <label className="block text-sm font-medium text-gray-700">Password</label>
                <button type="button" className="text-xs text-green-600 hover:underline">Lupa password?</button>
              </div>
              <div className="relative">
                <Lock size={16} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400"/>
                <input type={showPw ? "text" : "password"} value={form.password} onChange={e => setForm({...form, password: e.target.value})}
                  className="w-full pl-10 pr-11 py-3 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-400 focus:border-transparent"
                  placeholder="••••••••" autoComplete="current-password"/>
                <button type="button" onClick={() => setShowPw(!showPw)} className="absolute right-3.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                  {showPw ? <EyeOff size={16}/> : <Eye size={16}/>}
                </button>
              </div>
            </div>
            <button type="submit" disabled={loading}
              className="w-full bg-green-500 hover:bg-green-600 text-white font-semibold py-3 rounded-xl transition-colors flex items-center justify-center gap-2 disabled:opacity-60">
              {loading ? <><RefreshCw size={16} className="animate-spin"/>Masuk...</> : <>Masuk<ArrowRight size={16}/></>}
            </button>
          </form>
          <div className="mt-6 text-center text-sm text-gray-500">
            Belum punya akun?{" "}
            <button onClick={goRegister} className="text-green-600 font-semibold hover:underline">Daftar gratis</button>
          </div>
          <div className="mt-4 pt-4 border-t border-gray-100 text-xs text-center text-gray-400">
            Dengan masuk, Anda menyetujui <span className="text-green-600 cursor-pointer">Syarat & Ketentuan</span> kami
          </div>
        </div>
      </div>
    </div>
  );
}

function RegisterPage({ onLogin, goLogin }) {
  const [step, setStep] = useState(1);
  const [form, setForm] = useState({ name:"", email:"", phone:"", company:"", website:"", password:"", confirm:"" });
  const [loading, setLoading] = useState(false);
  const [showPw, setShowPw] = useState(false);
  const [error, setError] = useState("");

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError("");
    if (step === 1) {
      if (!form.name || !form.email || !form.phone) { setError("Semua field wajib diisi."); return; }
      setStep(2); return;
    }
    if (form.password !== form.confirm) { setError("Password tidak cocok."); return; }
    if (form.password.length < 8) { setError("Password minimal 8 karakter."); return; }
    setLoading(true);
    await new Promise(r => setTimeout(r, 1200));
    setLoading(false);
    onLogin({...MOCK_USER, name: form.name, email: form.email, company: form.company, website: form.website});
  };

  return (
    <div className="min-h-screen bg-gradient-to-br from-gray-900 via-gray-800 to-gray-900 flex items-center justify-center p-4">
      <div className="w-full max-w-md">
        <div className="text-center mb-8">
          <div className="inline-flex items-center justify-center w-16 h-16 bg-green-500 rounded-2xl shadow-lg mb-4">
            <span className="text-white text-3xl font-black">T</span>
          </div>
          <h1 className="text-2xl font-bold text-white">Buat Akun Baru</h1>
          <p className="text-gray-400 text-sm mt-1">Mulai gratis, upgrade kapan saja</p>
        </div>

        {/* Step indicator */}
        <div className="flex items-center justify-center gap-3 mb-6">
          {[1, 2].map(s => (
            <div key={s} className="flex items-center gap-2">
              <div className={`w-8 h-8 rounded-full flex items-center justify-center text-sm font-bold transition-colors ${step >= s ? "bg-green-500 text-white" : "bg-gray-700 text-gray-400"}`}>{s}</div>
              {s < 2 && <div className={`w-12 h-0.5 ${step > s ? "bg-green-500" : "bg-gray-700"}`}/>}
            </div>
          ))}
        </div>

        <div className="bg-white rounded-2xl shadow-2xl p-8">
          <form onSubmit={handleSubmit} className="space-y-4">
            {error && (
              <div className="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                <AlertTriangle size={15}/> {error}
              </div>
            )}

            {step === 1 && (
              <>
                <h3 className="font-semibold text-gray-800 mb-3">Informasi Dasar</h3>
                {[
                  {label:"Nama Lengkap *",key:"name",icon:User,placeholder:"John Doe",type:"text"},
                  {label:"Email *",key:"email",icon:Mail,placeholder:"email@domain.com",type:"email"},
                  {label:"Nomor WhatsApp *",key:"phone",icon:Phone,placeholder:"6281234567890",type:"tel"},
                  {label:"Nama Perusahaan",key:"company",icon:Building,placeholder:"PT Contoh Media",type:"text"},
                  {label:"Website / Domain",key:"website",icon:Globe,placeholder:"contoh.com",type:"text"},
                ].map(f => (
                  <div key={f.key}>
                    <label className="block text-sm font-medium text-gray-700 mb-1.5">{f.label}</label>
                    <div className="relative">
                      <f.icon size={16} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400"/>
                      <input type={f.type} value={form[f.key]} onChange={e => setForm({...form, [f.key]: e.target.value})}
                        className="w-full pl-10 pr-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-400"
                        placeholder={f.placeholder}/>
                    </div>
                  </div>
                ))}
              </>
            )}

            {step === 2 && (
              <>
                <h3 className="font-semibold text-gray-800 mb-3">Buat Password</h3>
                {[
                  {label:"Password *",key:"password",placeholder:"Min. 8 karakter"},
                  {label:"Konfirmasi Password *",key:"confirm",placeholder:"Ulangi password"},
                ].map(f => (
                  <div key={f.key}>
                    <label className="block text-sm font-medium text-gray-700 mb-1.5">{f.label}</label>
                    <div className="relative">
                      <Lock size={16} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400"/>
                      <input type={showPw ? "text" : "password"} value={form[f.key]} onChange={e => setForm({...form, [f.key]: e.target.value})}
                        className="w-full pl-10 pr-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-400"
                        placeholder={f.placeholder}/>
                    </div>
                  </div>
                ))}
                <div className="flex items-center gap-2">
                  <input type="checkbox" id="showpw" onChange={e => setShowPw(e.target.checked)} className="rounded"/>
                  <label htmlFor="showpw" className="text-xs text-gray-600">Tampilkan password</label>
                </div>
                <div className="bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs text-blue-700 space-y-1">
                  {["Min. 8 karakter","Kombinasi huruf & angka direkomendasikan"].map(r=>(
                    <div key={r} className="flex items-center gap-1.5"><CheckCircle size={12}/>{r}</div>
                  ))}
                </div>
              </>
            )}

            <div className="flex gap-3 pt-2">
              {step === 2 && (
                <button type="button" onClick={()=>setStep(1)} className="flex-1 border border-gray-200 text-gray-600 font-medium py-3 rounded-xl text-sm hover:bg-gray-50">
                  ← Kembali
                </button>
              )}
              <button type="submit" disabled={loading}
                className="flex-1 bg-green-500 hover:bg-green-600 text-white font-semibold py-3 rounded-xl transition-colors flex items-center justify-center gap-2 disabled:opacity-60">
                {loading ? <><RefreshCw size={16} className="animate-spin"/>Memproses...</> : step === 1 ? <>Lanjut<ArrowRight size={16}/></> : <>Buat Akun<CheckCircle size={16}/></>}
              </button>
            </div>
          </form>
          <div className="mt-5 text-center text-sm text-gray-500">
            Sudah punya akun?{" "}
            <button onClick={goLogin} className="text-green-600 font-semibold hover:underline">Masuk</button>
          </div>
        </div>
      </div>
    </div>
  );
}

// ─── Customer Dashboard Pages ─────────────────────────────────────────────────
function DashboardHome({ user }) {
  const s = MOCK_STATS;
  const lic = MOCK_LICENSE;
  const subUsagePct = pct(lic.current_subscribers, lic.max_subscribers);
  const blastUsagePct = pct(lic.blast_used, lic.max_blast > 999000 ? lic.blast_used + lic.blast_remaining : lic.max_blast);

  return (
    <div className="space-y-6">
      {/* Welcome */}
      <div className="bg-gradient-to-r from-green-600 to-teal-600 rounded-2xl p-6 text-white">
        <div className="flex items-center justify-between flex-wrap gap-4">
          <div>
            <p className="text-green-100 text-sm">Selamat datang kembali 👋</p>
            <h2 className="text-2xl font-bold mt-0.5">{user.name}</h2>
            <p className="text-green-100 text-sm mt-1">{user.company} · {user.website}</p>
          </div>
          <div className="bg-white/20 rounded-xl px-5 py-3 text-center">
            <div className="text-xs text-green-100 mb-0.5">Plan Aktif</div>
            <div className="text-xl font-bold">{lic.plan.toUpperCase()}</div>
            <div className="text-xs text-green-100 mt-0.5">{lic.days_left} hari tersisa</div>
          </div>
        </div>
      </div>

      {/* License usage bar */}
      <div className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
        <div className="flex items-center justify-between mb-4">
          <div className="font-semibold text-gray-800">Penggunaan Lisensi</div>
          <span className={`text-xs font-medium px-2.5 py-1 rounded-full ${lic.days_left < 14 ? "bg-red-100 text-red-700" : lic.days_left < 30 ? "bg-yellow-100 text-yellow-700" : "bg-green-100 text-green-700"}`}>
            {lic.days_left < 14 ? "⚠ Segera Perpanjang" : lic.days_left < 30 ? "⏰ Expire Soon" : `✓ Aktif s/d ${lic.expires}`}
          </span>
        </div>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
          <div>
            <div className="flex justify-between text-sm mb-2">
              <span className="text-gray-600">Subscriber</span>
              <span className="font-semibold">{fmtNum(lic.current_subscribers)} / {fmtNum(lic.max_subscribers)}</span>
            </div>
            <div className="h-2.5 bg-gray-100 rounded-full overflow-hidden">
              <div className="h-full bg-blue-500 rounded-full transition-all" style={{width:`${Math.min(subUsagePct,100)}%`}}/>
            </div>
            <div className="text-xs text-gray-400 mt-1">{subUsagePct}% terpakai</div>
          </div>
          <div>
            <div className="flex justify-between text-sm mb-2">
              <span className="text-gray-600">Blast Bulan Ini</span>
              <span className="font-semibold">{fmtNum(lic.blast_used)} / {lic.max_blast > 999000 ? "Unlimited" : fmtNum(lic.max_blast)}</span>
            </div>
            <div className="h-2.5 bg-gray-100 rounded-full overflow-hidden">
              <div className="h-full bg-purple-500 rounded-full" style={{width:`${lic.max_blast > 999000 ? 28 : Math.min(blastUsagePct,100)}%`}}/>
            </div>
            <div className="text-xs text-gray-400 mt-1">{lic.max_blast > 999000 ? "Unlimited" : `${blastUsagePct}% terpakai`}</div>
          </div>
        </div>
      </div>

      {/* Stats */}
      <div className="grid grid-cols-2 md:grid-cols-3 gap-4">
        {[
          {icon:Users,    label:"Total Subscriber",  value:fmtNum(s.total_subscribers), sub:"↑ "+fmtNum(s.new_subs_week)+" minggu ini",   color:"blue"},
          {icon:Send,     label:"Terkirim Bulan Ini", value:fmtNum(s.sent_month),        sub:"↓ "+s.unsub_rate+"% unsub rate",              color:"green"},
          {icon:TrendingUp,label:"Click-Through Rate",value:s.ctr+"%",                   sub:fmtNum(s.click_month)+" total klik",           color:"purple"},
        ].map(m=>(
          <div key={m.label} className="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
            <div className={`w-9 h-9 rounded-lg flex items-center justify-center mb-3 ${{blue:"bg-blue-50 text-blue-600",green:"bg-green-50 text-green-600",purple:"bg-purple-50 text-purple-600"}[m.color]}`}><m.icon size={16}/></div>
            <div className="text-2xl font-bold text-gray-900">{m.value}</div>
            <div className="text-xs text-gray-500 mt-0.5">{m.label}</div>
            <div className="text-xs text-gray-400 mt-1">{m.sub}</div>
          </div>
        ))}
      </div>

      {/* Chart + Campaigns */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
          <div className="font-semibold text-gray-800 text-sm mb-4">Trend Subscriber & Pesan (7 Hari)</div>
          <ResponsiveContainer width="100%" height={180}>
            <AreaChart data={MOCK_TREND}>
              <defs>
                <linearGradient id="gs" x1="0" y1="0" x2="0" y2="1"><stop offset="5%" stopColor="#378ADD" stopOpacity={0.15}/><stop offset="95%" stopColor="#378ADD" stopOpacity={0}/></linearGradient>
                <linearGradient id="gm" x1="0" y1="0" x2="0" y2="1"><stop offset="5%" stopColor="#1D9E75" stopOpacity={0.15}/><stop offset="95%" stopColor="#1D9E75" stopOpacity={0}/></linearGradient>
              </defs>
              <CartesianGrid strokeDasharray="3 3" stroke="#f0f0f0"/>
              <XAxis dataKey="d" tick={{fontSize:10}}/>
              <YAxis tick={{fontSize:10}}/>
              <Tooltip labelStyle={{fontSize:12}}/>
              <Area type="monotone" dataKey="subs" stroke="#378ADD" fill="url(#gs)" strokeWidth={2} name="Subscriber"/>
              <Area type="monotone" dataKey="sent" stroke="#1D9E75" fill="url(#gm)" strokeWidth={2} name="Terkirim"/>
            </AreaChart>
          </ResponsiveContainer>
        </div>
        <div className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
          <div className="font-semibold text-gray-800 text-sm mb-4">Campaign Terbaru</div>
          <div className="space-y-3">
            {MOCK_CAMPAIGNS.map(c=>(
              <div key={c.id} className="flex items-center justify-between text-sm">
                <div className="min-w-0 flex-1 pr-3">
                  <div className="font-medium text-gray-800 truncate text-xs">{c.name}</div>
                  <div className="text-xs text-gray-400">{c.date}</div>
                </div>
                <div className="flex items-center gap-3 shrink-0">
                  <div className="text-right">
                    <div className="text-xs font-semibold text-green-700">{c.ctr}</div>
                    <div className="text-xs text-gray-400">CTR</div>
                  </div>
                  <span className={`text-xs px-2 py-0.5 rounded-full font-medium ${c.status==="completed"?"bg-green-100 text-green-700":"bg-yellow-100 text-yellow-700"}`}>{c.status}</span>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}

function LicensePage({ setPage: gotoPage }) {
  const lic = MOCK_LICENSE;
  const [copied, setCopied] = useState(false);
  const copyKey = () => { navigator.clipboard?.writeText(lic.key); setCopied(true); setTimeout(()=>setCopied(false),2000); };

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div><h2 className="text-lg font-semibold text-gray-900">Lisensi Saya</h2><p className="text-sm text-gray-500">Kelola dan pantau lisensi plugin Anda</p></div>
        <button onClick={()=>gotoPage("billing")} className="flex items-center gap-2 bg-green-500 text-white px-4 py-2 rounded-xl text-sm font-medium hover:bg-green-600">
          <RefreshCw size={14}/>Perpanjang / Upgrade
        </button>
      </div>

      {/* License card */}
      <div className="bg-gradient-to-r from-gray-900 to-gray-800 rounded-2xl p-6 text-white shadow-xl">
        <div className="flex items-start justify-between flex-wrap gap-4">
          <div>
            <div className="text-gray-400 text-xs mb-1">License Key</div>
            <div className="flex items-center gap-3">
              <code className="text-xl font-bold tracking-widest">{lic.key}</code>
              <button onClick={copyKey} className="text-gray-400 hover:text-white transition-colors">
                {copied ? <CheckCircle size={16} className="text-green-400"/> : <Copy size={16}/>}
              </button>
            </div>
          </div>
          <div className="flex items-center gap-2 bg-green-500/20 border border-green-500/40 rounded-xl px-4 py-2">
            <div className="w-2 h-2 rounded-full bg-green-400 animate-pulse"/>
            <span className="text-green-300 text-sm font-medium">{lic.status.toUpperCase()}</span>
          </div>
        </div>
        <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mt-6 pt-6 border-t border-white/10">
          {[["Plan",lic.plan.toUpperCase()],["Domain Lock",lic.domains[0]],["Berlaku","15 Jan 2025"],["Expire","15 Jul 2025"]].map(([l,v])=>(
            <div key={l}><div className="text-gray-400 text-xs">{l}</div><div className="font-semibold text-sm mt-0.5">{v}</div></div>
          ))}
        </div>
      </div>

      {/* Features */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
          <div className="font-semibold text-gray-800 mb-4">Fitur Termasuk</div>
          <div className="space-y-3">
            {[
              ["Max Subscriber", fmtNum(lic.max_subscribers), true],
              ["Blast Bulanan", "Unlimited", true],
              ["Max Domain", lic.max_domains+" website", true],
              ["AI Caption Generator", lic.has_ai, lic.has_ai],
              ["Full Analytics", lic.has_analytics, lic.has_analytics],
              ["White Label", false, false],
            ].map(([label, value, ok])=>(
              <div key={label} className="flex items-center justify-between text-sm">
                <span className="text-gray-600">{label}</span>
                <div className="flex items-center gap-1.5">
                  {typeof value === "boolean" ? null : <span className="font-semibold text-gray-800">{value}</span>}
                  {ok ? <CheckCircle size={14} className="text-green-500"/> : <span className="text-gray-300">✗</span>}
                </div>
              </div>
            ))}
          </div>
        </div>
        <div className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
          <div className="font-semibold text-gray-800 mb-4">Usage Bulan Ini</div>
          <div className="space-y-4">
            {[
              ["Subscriber",lic.current_subscribers,lic.max_subscribers,"#378ADD"],
              ["Blast Terkirim",lic.blast_used,999999,"#7F77DD"],
            ].map(([label,used,max,color])=>{
              const p = max > 999000 ? 28 : pct(used, max);
              return (
                <div key={label}>
                  <div className="flex justify-between text-sm mb-1.5">
                    <span className="text-gray-600">{label}</span>
                    <span className="font-semibold text-gray-800">{fmtNum(used)}{max <= 999000 ? ` / ${fmtNum(max)}` : " / ∞"}</span>
                  </div>
                  <div className="h-2.5 bg-gray-100 rounded-full overflow-hidden">
                    <div className="h-full rounded-full transition-all" style={{width:`${Math.min(p,100)}%`, background:color}}/>
                  </div>
                </div>
              );
            })}
          </div>
          <div className="mt-5 pt-5 border-t border-gray-100">
            <div className="text-sm font-semibold text-gray-800 mb-3">Domain Terdaftar</div>
            {lic.domains.map(d => (
              <div key={d} className="flex items-center gap-2 text-sm">
                <Globe size={14} className="text-green-500"/><span className="font-mono text-gray-700">{d}</span>
                <span className="text-xs text-green-600 font-medium bg-green-50 px-2 py-0.5 rounded-full ml-auto">Aktif</span>
              </div>
            ))}
            {lic.max_domains > lic.domains.length && (
              <div className="text-xs text-gray-400 mt-2">+ {lic.max_domains - lic.domains.length} slot domain tersedia</div>
            )}
          </div>
        </div>
      </div>

      {/* Downloads */}
      <div className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
        <div className="font-semibold text-gray-800 mb-4">Download Plugin</div>
        <div className="flex items-center justify-between flex-wrap gap-4">
          <div>
            <div className="font-medium text-gray-800">Trustora WA News Booster v2.1.0</div>
            <div className="text-sm text-gray-500 mt-0.5">Compatible: WordPress 6.0+ · PHP 7.4+ · Release: 15 Mei 2025</div>
          </div>
          <button className="flex items-center gap-2 bg-gray-900 text-white px-5 py-2.5 rounded-xl text-sm font-medium hover:bg-gray-800">
            <Download size={15}/>Download Plugin
          </button>
        </div>
      </div>
    </div>
  );
}

function BillingPage() {
  const [cycle, setCycle] = useState("monthly");
  const [selectedPlan, setSelectedPlan] = useState(null);
  const [payStep, setPayStep] = useState(0); // 0=plans, 1=confirm, 2=payment, 3=success
  const [payMethod, setPayMethod] = useState("");
  const [paying, setPaying] = useState(false);

  const handleBuy = (plan) => { setSelectedPlan(plan); setPayStep(1); };
  const handlePay = async () => {
    if (!payMethod) return;
    setPaying(true);
    await new Promise(r => setTimeout(r, 1500));
    setPaying(false);
    setPayStep(3);
  };

  const METHODS = [
    {id:"va_bca",name:"Virtual Account BCA",icon:"🏦"},
    {id:"va_mandiri",name:"Virtual Account Mandiri",icon:"🏦"},
    {id:"qris",name:"QRIS (GoPay, OVO, Dana, dll)",icon:"📱"},
    {id:"gopay",name:"GoPay",icon:"💚"},
    {id:"ovo",name:"OVO",icon:"💜"},
    {id:"dana",name:"DANA",icon:"💙"},
    {id:"transfer",name:"Transfer Bank Manual",icon:"🏧"},
  ];

  if (payStep === 3) return (
    <div className="flex flex-col items-center justify-center min-h-96 text-center space-y-5">
      <div className="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center">
        <CheckCircle size={40} className="text-green-500"/>
      </div>
      <div>
        <h2 className="text-2xl font-bold text-gray-900">Pembayaran Berhasil! 🎉</h2>
        <p className="text-gray-500 mt-2">Lisensi <b>{selectedPlan?.name}</b> telah aktif secara otomatis.</p>
        <p className="text-sm text-gray-400 mt-1">Notifikasi WhatsApp telah dikirim ke nomor Anda.</p>
      </div>
      <div className="bg-green-50 border border-green-200 rounded-xl px-6 py-4 text-sm text-green-800 max-w-sm">
        ✅ Lisensi aktif • Plugin siap digunakan • Cek WhatsApp Anda untuk detail aktivasi
      </div>
      <button onClick={()=>setPayStep(0)} className="bg-green-500 text-white px-6 py-2.5 rounded-xl font-medium hover:bg-green-600">
        Kembali ke Dashboard
      </button>
    </div>
  );

  if (payStep === 2) return (
    <div className="max-w-lg mx-auto space-y-5">
      <button onClick={()=>setPayStep(1)} className="text-sm text-gray-500 hover:text-gray-800 flex items-center gap-1">← Kembali</button>
      <div className="bg-white border border-gray-200 rounded-2xl p-6 shadow-sm">
        <h3 className="font-bold text-gray-900 mb-1">Pilih Metode Pembayaran</h3>
        <p className="text-sm text-gray-500 mb-5">Pembayaran diproses via Duitku Payment Gateway (aman & terpercaya)</p>
        <div className="space-y-2">
          {METHODS.map(m=>(
            <button key={m.id} onClick={()=>setPayMethod(m.id)}
              className={`w-full flex items-center gap-3 p-3.5 rounded-xl border text-sm transition-colors ${payMethod===m.id?"border-green-500 bg-green-50":"border-gray-200 hover:border-gray-300 hover:bg-gray-50"}`}>
              <span className="text-xl">{m.icon}</span>
              <span className="font-medium text-gray-800">{m.name}</span>
              {payMethod===m.id && <CheckCircle size={16} className="text-green-500 ml-auto"/>}
            </button>
          ))}
        </div>
        <div className="mt-5 pt-5 border-t border-gray-100">
          <div className="flex justify-between text-sm mb-1"><span className="text-gray-600">Subtotal</span><span>{fmtRp(selectedPlan?.[cycle==="monthly"?"price_m":"price_y"])}</span></div>
          <div className="flex justify-between text-sm mb-3"><span className="text-gray-600">PPN 11%</span><span>{fmtRp(Math.round((selectedPlan?.[cycle==="monthly"?"price_m":"price_y"]||0)*0.11))}</span></div>
          <div className="flex justify-between font-bold text-base"><span>Total</span><span className="text-green-700">{fmtRp(Math.round((selectedPlan?.[cycle==="monthly"?"price_m":"price_y"]||0)*1.11))}</span></div>
        </div>
        <button onClick={handlePay} disabled={!payMethod||paying}
          className="w-full mt-5 bg-green-500 hover:bg-green-600 text-white font-bold py-3.5 rounded-xl transition-colors disabled:opacity-60 flex items-center justify-center gap-2">
          {paying ? <><RefreshCw size={16} className="animate-spin"/>Memproses...</> : <>🔒 Bayar Sekarang {fmtRp(Math.round((selectedPlan?.[cycle==="monthly"?"price_m":"price_y"]||0)*1.11))}</>}
        </button>
        <p className="text-xs text-center text-gray-400 mt-3">🔒 Pembayaran diamankan oleh Duitku & SSL encryption</p>
      </div>
    </div>
  );

  if (payStep === 1 && selectedPlan) return (
    <div className="max-w-lg mx-auto space-y-5">
      <button onClick={()=>setPayStep(0)} className="text-sm text-gray-500 hover:text-gray-800 flex items-center gap-1">← Kembali</button>
      <div className="bg-white border border-gray-200 rounded-2xl p-6 shadow-sm">
        <h3 className="font-bold text-gray-900 mb-5">Konfirmasi Pesanan</h3>
        <div className="bg-gray-50 rounded-xl p-4 space-y-2 text-sm">
          <div className="flex justify-between"><span className="text-gray-500">Paket</span><span className="font-semibold">{selectedPlan.name}</span></div>
          <div className="flex justify-between"><span className="text-gray-500">Siklus</span><span className="font-semibold">{cycle==="monthly"?"Bulanan":"Tahunan"}</span></div>
          <div className="flex justify-between"><span className="text-gray-500">Harga</span><span className="font-semibold">{fmtRp(selectedPlan[cycle==="monthly"?"price_m":"price_y"])}</span></div>
          <div className="flex justify-between border-t border-gray-200 pt-2 mt-2"><span className="font-bold">Mulai berlaku</span><span className="font-bold text-green-700">Setelah pembayaran</span></div>
        </div>
        <div className="mt-4 bg-green-50 border border-green-200 rounded-xl p-4 text-sm text-green-800 space-y-1.5">
          {["✅ Lisensi aktif otomatis setelah bayar","📱 Notifikasi WhatsApp dikirim ke nomor Anda","🔑 License key dapat diakses di halaman Lisensi","📧 Invoice dikirim via email"].map(f=>(
            <div key={f}>{f}</div>
          ))}
        </div>
        {cycle==="yearly" && <div className="mt-3 bg-yellow-50 border border-yellow-200 rounded-xl p-3 text-xs text-yellow-800">🎁 Hemat ~17% dengan bayar tahunan vs bulanan!</div>}
        <button onClick={()=>setPayStep(2)} className="w-full mt-5 bg-green-500 hover:bg-green-600 text-white font-bold py-3.5 rounded-xl transition-colors">
          Lanjut ke Pembayaran →
        </button>
      </div>
    </div>
  );

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between flex-wrap gap-4">
        <div><h2 className="text-lg font-semibold text-gray-900">Upgrade / Perpanjang Lisensi</h2><p className="text-sm text-gray-500">Pilih paket yang sesuai kebutuhan Anda</p></div>
        <div className="flex items-center gap-1 bg-gray-100 rounded-xl p-1">
          {[["monthly","Bulanan"],["yearly","Tahunan (Hemat 17%)"]].map(([v,l])=>(
            <button key={v} onClick={()=>setCycle(v)} className={`px-4 py-1.5 rounded-lg text-sm font-medium transition-colors ${cycle===v?"bg-white text-gray-900 shadow-sm":"text-gray-500"}`}>{l}</button>
          ))}
        </div>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-5">
        {PLANS.map(plan=>(
          <div key={plan.slug} className={`relative bg-white border rounded-2xl p-5 shadow-sm flex flex-col ${plan.popular?"border-purple-400 ring-2 ring-purple-200":"border-gray-200"}`}>
            {plan.popular && <div className="absolute -top-3 left-1/2 -translate-x-1/2 bg-purple-600 text-white text-xs font-bold px-4 py-1 rounded-full flex items-center gap-1"><Star size={10}/>Paling Populer</div>}
            <div className="font-bold text-gray-900 text-lg">{plan.name}</div>
            <div className="mt-3 mb-1">
              <span className="text-3xl font-black" style={{color:plan.color}}>{fmtRp(cycle==="monthly"?plan.price_m:plan.price_y)}</span>
              <span className="text-gray-400 text-sm">/{cycle==="monthly"?"bln":"thn"}</span>
            </div>
            {cycle==="yearly" && <div className="text-xs text-green-600 font-medium mb-3">Hemat {fmtRp(plan.price_m*12-plan.price_y)}</div>}
            <div className="text-xs text-gray-500 mb-4">Max {plan.subs} subscriber · {plan.blast}</div>
            <ul className="space-y-2 flex-1 mb-5">
              {plan.features.map(f=>(
                <li key={f} className="flex items-center gap-2 text-xs text-gray-700"><CheckCircle size={13} className="text-green-500 shrink-0"/>{f}</li>
              ))}
            </ul>
            <button onClick={()=>handleBuy(plan)}
              className="w-full py-2.5 rounded-xl text-sm font-bold transition-colors"
              style={plan.popular?{background:"#7F77DD",color:"white"}:{background:"transparent",border:"2px solid"+plan.color,color:plan.color}}>
              {MOCK_LICENSE.plan===plan.slug?"Perpanjang":"Pilih "+plan.name}
            </button>
          </div>
        ))}
      </div>

      {/* Invoices */}
      <div className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
        <div className="font-semibold text-gray-800 mb-4">Riwayat Pembayaran</div>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead><tr className="border-b border-gray-100">{["Invoice","Plan","Siklus","Jumlah","Metode","Status","Tanggal",""].map(h=>(
              <th key={h} className="text-left py-2 pr-4 text-xs font-semibold text-gray-500 uppercase">{h}</th>
            ))}</tr></thead>
            <tbody className="divide-y divide-gray-50">
            {MOCK_INVOICES.map(inv=>(
              <tr key={inv.id} className="hover:bg-gray-50">
                <td className="py-3 pr-4 font-mono text-xs font-semibold text-gray-700">{inv.id}</td>
                <td className="py-3 pr-4">{inv.plan}</td>
                <td className="py-3 pr-4 text-xs text-gray-500">{inv.cycle}</td>
                <td className="py-3 pr-4 font-semibold">{fmtRp(inv.amount)}</td>
                <td className="py-3 pr-4 text-xs text-gray-600">{inv.method}</td>
                <td className="py-3 pr-4"><span className="text-xs bg-green-100 text-green-700 px-2 py-0.5 rounded-full font-medium">{inv.status}</span></td>
                <td className="py-3 pr-4 text-xs text-gray-400">{inv.date}</td>
                <td className="py-3"><button className="text-xs text-blue-600 hover:underline flex items-center gap-0.5"><Download size={11}/>PDF</button></td>
              </tr>
            ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}

function SupportPage() {
  const [newTicket, setNewTicket] = useState(false);
  const [form, setForm] = useState({subject:"",message:"",priority:"normal"});
  const [submitted, setSubmitted] = useState(false);

  const handleSubmit = async (e) => {
    e.preventDefault();
    await new Promise(r=>setTimeout(r,800));
    setSubmitted(true);
    setTimeout(()=>{setSubmitted(false);setNewTicket(false);setForm({subject:"",message:"",priority:"normal"});},2000);
  };

  return (
    <div className="space-y-5">
      <div className="flex items-center justify-between">
        <div><h2 className="text-lg font-semibold text-gray-900">Support & Bantuan</h2><p className="text-sm text-gray-500">Kami siap membantu Anda</p></div>
        <button onClick={()=>setNewTicket(!newTicket)} className="flex items-center gap-2 bg-green-500 text-white px-4 py-2 rounded-xl text-sm font-medium hover:bg-green-600"><Plus size={14}/>Buat Tiket</button>
      </div>

      {newTicket && (
        <div className="bg-white border border-gray-200 rounded-2xl p-5 shadow-sm">
          <h3 className="font-semibold text-gray-800 mb-4">Tiket Baru</h3>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div><label className="text-sm font-medium text-gray-700 mb-1.5 block">Subjek *</label>
              <input value={form.subject} onChange={e=>setForm({...form,subject:e.target.value})} className="w-full border border-gray-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" placeholder="Contoh: Gateway tidak bisa konek"/></div>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div><label className="text-sm font-medium text-gray-700 mb-1.5 block">Prioritas</label>
                <select value={form.priority} onChange={e=>setForm({...form,priority:e.target.value})} className="w-full border border-gray-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                  <option value="low">Rendah</option><option value="normal">Normal</option><option value="high">Tinggi</option><option value="urgent">Urgent</option>
                </select></div>
            </div>
            <div><label className="text-sm font-medium text-gray-700 mb-1.5 block">Pesan *</label>
              <textarea value={form.message} onChange={e=>setForm({...form,message:e.target.value})} rows={4} className="w-full border border-gray-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400 resize-none" placeholder="Jelaskan masalah Anda secara detail..."/></div>
            <button type="submit" disabled={submitted} className="bg-green-500 text-white px-6 py-2.5 rounded-xl text-sm font-medium hover:bg-green-600 disabled:opacity-60">
              {submitted ? "✅ Terkirim!" : "Kirim Tiket"}
            </button>
          </form>
        </div>
      )}

      <div className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
        <div className="font-semibold text-gray-800 mb-4">Tiket Saya</div>
        <div className="divide-y divide-gray-100">
          {MOCK_TICKETS.map(t=>(
            <div key={t.id} className="py-4">
              <div className="flex items-center gap-3 flex-wrap">
                <div className="flex-1"><div className="font-medium text-gray-800 text-sm">{t.subject}</div><div className="text-xs text-gray-400 mt-0.5">{t.date}</div></div>
                <span className={`text-xs px-2.5 py-1 rounded-full font-medium ${t.status==="resolved"?"bg-green-100 text-green-700":"bg-yellow-100 text-yellow-700"}`}>{t.status}</span>
              </div>
              {t.reply && (
                <div className="mt-3 bg-gray-50 rounded-xl p-3 text-sm text-gray-700">
                  <div className="text-xs text-gray-400 mb-1">Balasan Admin:</div>
                  {t.reply}
                </div>
              )}
            </div>
          ))}
        </div>
      </div>

      {/* Quick links */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        {[["📖 Dokumentasi","Panduan setup, FAQ, dan tutorial lengkap","Buka Docs →"],["🎥 Video Tutorial","Cara setup gateway, import subscriber, dll","Tonton →"],["💬 Komunitas","Group WhatsApp pengguna Trustora","Bergabung →"]].map(([t,d,l])=>(
          <div key={t} className="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
            <div className="font-semibold text-gray-800 text-sm">{t}</div>
            <div className="text-xs text-gray-500 mt-1 mb-3">{d}</div>
            <button className="text-xs text-green-600 hover:underline font-medium">{l}</button>
          </div>
        ))}
      </div>
    </div>
  );
}

function ProfilePage({ user, onLogout }) {
  const [form, setForm] = useState({name:user.name,email:user.email,phone:user.phone||"",company:user.company||"",website:user.website||""});
  const [saved, setSaved] = useState(false);
  const save = async (e) => { e.preventDefault(); await new Promise(r=>setTimeout(r,600)); setSaved(true); setTimeout(()=>setSaved(false),2000); };

  return (
    <div className="space-y-5 max-w-2xl">
      <div><h2 className="text-lg font-semibold text-gray-900">Profil Akun</h2><p className="text-sm text-gray-500">Kelola informasi akun Anda</p></div>
      <div className="bg-white border border-gray-200 rounded-2xl p-6 shadow-sm">
        <div className="flex items-center gap-4 mb-6">
          <div className="w-16 h-16 rounded-2xl bg-gradient-to-br from-green-500 to-teal-500 flex items-center justify-center text-white text-2xl font-bold">{user.name[0]}</div>
          <div><div className="font-bold text-gray-900">{user.name}</div><div className="text-sm text-gray-500">{user.email}</div><div className="text-xs text-green-600 font-medium mt-1">{MOCK_LICENSE.plan.toUpperCase()} Plan</div></div>
        </div>
        <form onSubmit={save} className="space-y-4">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {[["Nama Lengkap","name",User,"text"],["Email","email",Mail,"email"],["No. WhatsApp","phone",Phone,"tel"],["Perusahaan","company",Building,"text"],["Website","website",Globe,"text"]].map(([l,k,Icon,type])=>(
              <div key={k}>
                <label className="text-sm font-medium text-gray-700 mb-1.5 block">{l}</label>
                <div className="relative">
                  <Icon size={15} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400"/>
                  <input type={type} value={form[k]} onChange={e=>setForm({...form,[k]:e.target.value})} className="w-full pl-10 pr-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-400"/>
                </div>
              </div>
            ))}
          </div>
          <div className="flex items-center gap-3 pt-2">
            <button type="submit" className="bg-green-500 text-white px-6 py-2.5 rounded-xl text-sm font-medium hover:bg-green-600">{saved?"✅ Tersimpan!":"Simpan Perubahan"}</button>
            <button type="button" onClick={onLogout} className="flex items-center gap-2 border border-red-200 text-red-600 px-4 py-2.5 rounded-xl text-sm hover:bg-red-50"><LogOut size={14}/>Keluar</button>
          </div>
        </form>
      </div>
    </div>
  );
}

// ─── Customer Portal Shell ────────────────────────────────────────────────────
const PORTAL_NAV = [
  {id:"dashboard",  icon:BarChart2,   label:"Dashboard"},
  {id:"license",    icon:Key,         label:"Lisensi"},
  {id:"billing",    icon:CreditCard,  label:"Billing & Upgrade"},
  {id:"support",    icon:MessageSquare,label:"Support"},
  {id:"profile",    icon:Settings,    label:"Profil"},
];

function CustomerPortal({ user, onLogout }) {
  const [page, setPage] = useState("dashboard");
  const lic = MOCK_LICENSE;
  const daysLeft = lic.days_left;

  return (
    <div className="flex h-screen bg-gray-50">
      {/* Sidebar */}
      <aside className="w-60 bg-white border-r border-gray-200 flex flex-col shrink-0">
        <div className="px-5 py-5 border-b border-gray-100">
          <div className="flex items-center gap-2.5">
            <div className="w-8 h-8 bg-green-500 rounded-lg flex items-center justify-center text-white font-bold text-sm">T</div>
            <div><div className="text-gray-900 font-semibold text-sm leading-tight">Trustora</div><div className="text-gray-400 text-xs">Customer Portal</div></div>
          </div>
        </div>
        <nav className="flex-1 py-4 space-y-0.5 px-3">
          {PORTAL_NAV.map(n=>(
            <button key={n.id} onClick={()=>setPage(n.id)}
              className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors ${page===n.id?"bg-green-50 text-green-700 font-medium":"text-gray-500 hover:bg-gray-50 hover:text-gray-800"}`}>
              <n.icon size={16} className="shrink-0"/>
              <span>{n.label}</span>
              {n.id==="billing" && daysLeft <= 30 && <span className="ml-auto bg-orange-100 text-orange-700 text-xs px-1.5 py-0.5 rounded-full font-medium">{daysLeft}h</span>}
            </button>
          ))}
        </nav>
        {/* License status in sidebar */}
        <div className="p-3 border-t border-gray-100">
          <div className={`rounded-xl p-3 ${daysLeft <= 14 ? "bg-red-50 border border-red-200" : daysLeft <= 30 ? "bg-yellow-50 border border-yellow-200" : "bg-green-50 border border-green-100"}`}>
            <div className="text-xs font-semibold text-gray-700 mb-0.5">{lic.plan.toUpperCase()} Plan</div>
            <div className={`text-xs font-medium ${daysLeft<=14?"text-red-600":daysLeft<=30?"text-yellow-700":"text-green-700"}`}>
              {daysLeft <= 14 ? `⚠ Expire ${daysLeft} hari lagi!` : daysLeft <= 30 ? `⏰ ${daysLeft} hari tersisa` : `✓ Aktif · ${daysLeft} hari`}
            </div>
            {daysLeft <= 30 && <button onClick={()=>setPage("billing")} className="text-xs text-blue-600 hover:underline mt-1 block">Perpanjang →</button>}
          </div>
          <div className="flex items-center gap-2 mt-3 px-1">
            <div className="w-7 h-7 rounded-lg bg-gradient-to-br from-green-500 to-teal-500 flex items-center justify-center text-white text-xs font-bold">{user.name[0]}</div>
            <div className="flex-1 min-w-0"><div className="text-xs font-medium text-gray-800 truncate">{user.name}</div><div className="text-xs text-gray-400 truncate">{user.email}</div></div>
          </div>
        </div>
      </aside>

      {/* Main */}
      <div className="flex-1 flex flex-col min-w-0">
        {/* Topbar */}
        <header className="bg-white border-b border-gray-200 px-6 py-3 flex items-center gap-4">
          <div className="flex-1 text-sm font-semibold text-gray-800">{PORTAL_NAV.find(n=>n.id===page)?.label||"Dashboard"}</div>
          <div className="flex items-center gap-3">
            <button className="relative w-9 h-9 flex items-center justify-center rounded-xl hover:bg-gray-100 text-gray-500">
              <Bell size={17}/>
              {daysLeft <= 30 && <span className="absolute top-1.5 right-1.5 w-2 h-2 bg-orange-500 rounded-full"/>}
            </button>
            <button onClick={()=>setPage("profile")} className="flex items-center gap-2 hover:bg-gray-50 rounded-xl px-2 py-1.5 transition-colors">
              <div className="w-7 h-7 rounded-lg bg-gradient-to-br from-green-500 to-teal-500 flex items-center justify-center text-white text-xs font-bold">{user.name[0]}</div>
              <span className="text-sm text-gray-700 font-medium hidden sm:block">{user.name.split(" ")[0]}</span>
            </button>
          </div>
        </header>

        {/* Content */}
        <main className="flex-1 overflow-auto p-6">
          {page==="dashboard" && <DashboardHome user={user}/>}
          {page==="license"   && <LicensePage setPage={setPage}/>}
          {page==="billing"   && <BillingPage/>}
          {page==="support"   && <SupportPage/>}
          {page==="profile"   && <ProfilePage user={user} onLogout={onLogout}/>}
        </main>
      </div>
    </div>
  );
}

// ─── Root App ─────────────────────────────────────────────────────────────────
export default function CustomerPortalApp() {
  const [user, setUser] = useState(null);
  const [authMode, setAuthMode] = useState("login"); // login | register

  if (!user) {
    if (authMode === "register") return <RegisterPage onLogin={setUser} goLogin={()=>setAuthMode("login")}/>;
    return <LoginPage onLogin={setUser} goRegister={()=>setAuthMode("register")}/>;
  }
  return <CustomerPortal user={user} onLogout={()=>setUser(null)}/>;
}
