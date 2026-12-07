import { AppNav, embedded } from "@clawnify/app/client";
import { useEffect, useState } from "preact/hooks";
import { useApp } from "../context";
import { Menu, LayoutDashboard, CalendarDays, Clock, Users, UserCog, Sparkles, Package, LogOut, Settings, BookOpen, ShieldCheck, DollarSign, Check } from "lucide-preact";
import { useAccount, useTerms } from "@/lib/account";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { Badge } from "@/components/ui/badge";
import { Separator } from "@/components/ui/separator";
import { cn } from "@/lib/utils";
import type { View } from "../types";
import { IS_DEMO } from "@/lib/demo";

const navItems: { view: View; path: string; label: string; icon: typeof LayoutDashboard }[] = [
  { view: "dashboard", path: "/", label: "Dashboard", icon: LayoutDashboard },
  { view: "calendar", path: "/calendar", label: "Agenda", icon: CalendarDays },
  { view: "appointments", path: "/appointments", label: "Appuntamenti", icon: Clock },
  { view: "clients", path: "/clients", label: "Clienti", icon: Users },
  { view: "staff", path: "/staff", label: "Personale", icon: UserCog },
  { view: "services", path: "/services", label: "Servizi", icon: Sparkles },
  { view: "products", path: "/products", label: "Prodotti", icon: Package },
  { view: "settings", path: "/settings", label: "Impostazioni", icon: Settings },
  { view: "guide", path: "/guida", label: "Guida", icon: BookOpen },
];

/** Etichette del menu: personale, servizi e prodotti prendono il nome del tipo di attività. */
function useNavItems() {
  const t = useTerms();
  return navItems.map((item) =>
    item.view === "staff" ? { ...item, label: t.staffs }
      : item.view === "services" ? { ...item, label: t.services }
      : item.view === "products" ? { ...item, label: t.products }
      : item
  );
}

/** Pagine del sito (fuori dall'app): statistiche e pacchetti. */
function ExtraLinks() {
  if (IS_DEMO) return null;
  const cls = "flex min-h-11 w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-sidebar-foreground/70 transition-colors hover:bg-sidebar-accent/50 hover:text-sidebar-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring md:min-h-0";
  return (
    <>
      <a href="/statistiche" className={cls}>
        <DollarSign className="h-4 w-4" />
        Statistiche
      </a>
      <a href="/pacchetti" className={cls}>
        <Check className="h-4 w-4" />
        Pacchetti e carnet
      </a>
    </>
  );
}

/** Assistenza su WhatsApp: apre la chat con il messaggio già scritto (nome attività ed email). */
function SupportLink({ onNavigate }: { onNavigate?: () => void }) {
  const account = useAccount();
  const number = (account?.support_whatsapp ?? "").replace(/\D/g, "");
  if (IS_DEMO || !account || !number) return null;
  const text = `Ciao, ho bisogno di assistenza per Appuntamenti4me. Account: ${account.business_name} (${account.email})`;
  return (
    <a
      href={`https://wa.me/${number}?text=${encodeURIComponent(text)}`}
      target="_blank"
      rel="noopener noreferrer"
      onClick={() => onNavigate?.()}
      className="flex min-h-11 w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-sidebar-foreground/70 transition-colors hover:bg-sidebar-accent/50 hover:text-sidebar-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring md:min-h-0"
    >
      <svg viewBox="0 0 24 24" aria-hidden="true" className="h-4 w-4 shrink-0" fill="currentColor">
        <path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.78-1.48-1.75-1.65-2.05-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.6-.92-2.2-.24-.58-.49-.5-.67-.5h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.22 1.36.19 1.87.12.57-.09 1.75-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35zM12.05 21.5h-.01a9.4 9.4 0 0 1-4.8-1.31l-.34-.2-3.57.93.95-3.48-.22-.36a9.43 9.43 0 0 1-1.45-5.03c0-5.2 4.24-9.44 9.45-9.44 2.52 0 4.89.99 6.67 2.77a9.37 9.37 0 0 1 2.76 6.68c0 5.2-4.24 9.44-9.44 9.44zm8.04-17.48A11.3 11.3 0 0 0 12.05.7C5.78.7.68 5.8.68 12.06c0 2 .52 3.96 1.52 5.68L.58 23.3l5.7-1.5a11.33 11.33 0 0 0 5.77 1.47h.01c6.26 0 11.36-5.1 11.37-11.37 0-3.03-1.18-5.89-3.34-8.04z"/>
      </svg>
      Assistenza
    </a>
  );
}

function AdminLink() {
  const account = useAccount();
  if (!account?.is_admin) return null;
  return (
    <a
      href="/admin"
      className="flex min-h-11 w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-sidebar-foreground/70 transition-colors hover:bg-sidebar-accent/50 hover:text-sidebar-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring md:min-h-0"
    >
      <ShieldCheck className="h-4 w-4" />
      Amministrazione
    </a>
  );
}

function TrialBanner() {
  const account = useAccount();
  if (IS_DEMO) {
    return (
      <a href="/registrati" className="mx-2 mb-2 block rounded-md bg-primary px-3 py-2 text-center text-xs font-semibold text-primary-foreground hover:bg-primary/90">
        Ti piace? Inizia la prova gratuita
      </a>
    );
  }
  if (!account || account.plan.state !== "trial") return null;
  const days = account.plan.days_left;
  return (
    <a href="/abbonamento" className="mx-2 mb-2 block rounded-md bg-primary/10 px-3 py-2 text-xs font-medium text-primary hover:bg-primary/15">
      Prova gratuita: {days} {days === 1 ? "giorno rimasto" : "giorni rimasti"}. Scegli un piano
    </a>
  );
}

function SidebarContent({ currentView, onNavigate }: { currentView: View; onNavigate?: () => void }) {
  const { navigate, stats } = useApp();
  const items = useNavItems();
  const account = useAccount();
  const businessName = account?.business_name ?? "Appuntamenti";

  return (
    <div className="flex h-full min-h-0 flex-col bg-sidebar">
      <div className="flex items-center gap-2 px-4 py-5">
        <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-primary text-primary-foreground">
          <CalendarDays className="h-4 w-4" />
        </div>
        <span className="min-w-0 break-words text-base font-semibold text-sidebar-foreground">{businessName}</span>
      </div>
      <Separator />
      <nav aria-label="Navigazione principale" className="min-h-0 flex-1 space-y-1 overflow-y-auto px-2 py-3">
        <p className="mb-2 px-3 text-xs font-medium uppercase tracking-wider text-muted-foreground">Menu</p>
        {items.map((item) => (
          <button
            key={item.view}
            className={cn(
              "flex min-h-11 w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring md:min-h-0",
              currentView === item.view
                ? "bg-sidebar-accent text-sidebar-accent-foreground"
                : "text-sidebar-foreground/70 hover:bg-sidebar-accent/50 hover:text-sidebar-foreground"
            )}
            aria-current={currentView === item.view ? "page" : undefined}
            onClick={() => { navigate(item.path); onNavigate?.(); }}
          >
            <item.icon className="h-4 w-4" />
            <span className="flex-1 text-left">{item.label}</span>
            {item.view === "appointments" && stats.pending_requests > 0 && (
              <Badge variant="destructive" className="h-5 px-1.5 text-xs" title="Richieste da approvare">{stats.pending_requests}</Badge>
            )}
            {item.view === "appointments" && !(stats.pending_requests > 0) && stats.appointments > 0 && (
              <Badge variant="secondary" className="h-5 px-1.5 text-xs">{stats.appointments}</Badge>
            )}
            {item.view === "clients" && stats.clients > 0 && (
              <Badge variant="secondary" className="h-5 px-1.5 text-xs">{stats.clients}</Badge>
            )}
            {item.view === "products" && stats.low_stock_products > 0 && (
              <Badge variant="destructive" className="h-5 px-1.5 text-xs">{stats.low_stock_products}</Badge>
            )}
          </button>
        ))}
        <ExtraLinks />
        <SupportLink onNavigate={onNavigate} />
      </nav>
      <Separator />
      <div className="flex items-center justify-around px-4 py-4">
        <div className="text-center">
          <div className="text-lg font-bold text-sidebar-foreground">{stats.today_appointments}</div>
          <div className="text-xs text-muted-foreground">Oggi</div>
        </div>
        <div className="text-center">
          <div className="text-lg font-bold text-sidebar-foreground">{stats.upcoming_appointments}</div>
          <div className="text-xs text-muted-foreground">In arrivo</div>
        </div>
      </div>
      <Separator />
      <div className="px-2 py-3">
        <TrialBanner />
        <AdminLink />
        <a
          href={IS_DEMO ? "/" : "/logout"}
          className="flex min-h-11 w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-sidebar-foreground/70 transition-colors hover:bg-sidebar-accent/50 hover:text-sidebar-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring md:min-h-0"
        >
          <LogOut className="h-4 w-4" />
          {IS_DEMO ? "Esci dalla demo" : "Esci"}
        </a>
      </div>
    </div>
  );
}

export function Sidebar({ currentView }: { currentView: View }) {
  const [open, setOpen] = useState(false);
  const { navigate, stats } = useApp();
  const items = useNavItems();
  const account = useAccount();
  const businessName = account?.business_name ?? "Appuntamenti";

  useEffect(() => {
    const desktop = window.matchMedia("(min-width: 768px)");
    const closeOnDesktop = () => { if (desktop.matches) setOpen(false); };
    const closeOnHistory = () => setOpen(false);
    desktop.addEventListener("change", closeOnDesktop);
    window.addEventListener("popstate", closeOnHistory);
    return () => {
      desktop.removeEventListener("change", closeOnDesktop);
      window.removeEventListener("popstate", closeOnHistory);
    };
  }, []);

  if (embedded) {
    const icons = ["home", "calendar-days", "clock", "users", "users", "sparkles", "package", "settings", "book-open"];
    return <AppNav title={businessName} icon="calendar-days" active={currentView}
      groups={[{ items: items.map((item, index) => ({
        id: item.view, label: item.label, href: item.path, icon: icons[index],
        home: item.view === "dashboard",
        count: item.view === "appointments" ? stats.appointments || undefined
          : item.view === "clients" ? stats.clients || undefined
          : item.view === "products" ? stats.low_stock_products || undefined : undefined,
      })) }]}
      onNavigate={(item) => navigate(item.href || "/")} />;
  }

  return (
    <>
      <aside className="hidden w-60 shrink-0 border-r md:block">
        <SidebarContent currentView={currentView} />
      </aside>
      <header className="flex shrink-0 items-center justify-between gap-3 border-b bg-sidebar px-4 py-2 md:hidden">
        <span className="flex items-center gap-2 text-sm font-semibold">
          <CalendarDays className="h-4 w-4 text-primary" />
          {businessName}
        </span>
        <Dialog open={open} onOpenChange={setOpen}>
          <DialogTrigger asChild>
            <Button variant="outline" className="min-h-11" aria-label="Apri il menu">
              <Menu className="h-4 w-4" />
              Menu
            </Button>
          </DialogTrigger>
          <DialogContent aria-describedby={undefined} className="left-0 top-0 flex h-dvh w-80 max-w-[calc(100%-2rem)] translate-x-0 translate-y-0 flex-col gap-0 overflow-hidden rounded-none border-0 p-0 sm:rounded-none [&>button]:flex [&>button]:h-11 [&>button]:w-11 [&>button]:items-center [&>button]:justify-center [&>button]:right-2 [&>button]:top-3">
            <DialogTitle className="sr-only">Menu di navigazione</DialogTitle>
            <SidebarContent currentView={currentView} onNavigate={() => setOpen(false)} />
          </DialogContent>
        </Dialog>
      </header>
    </>
  );
}
