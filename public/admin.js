/*
 * GRADIN — espace administrateur
 * Même thème que le client. Login admin séparé.
 * Gère matchs, tarifs et tableau de bord des ventes.
 */
const TOKEN_KEY = "gradin_admin_token";
const SPORTS = [
  { id: "football", name: "Football" },
  { id: "basket", name: "Basket" },
  { id: "tennis", name: "Tennis" },
  { id: "ufc", name: "UFC" },
];
const STANDS = [
  { id: "nord", name: "Tribune Nord" },
  { id: "est", name: "Tribune Honneur" },
  { id: "sud", name: "Tribune Sud" },
  { id: "ouest", name: "Tribune Ouest" },
];
const DEFAULT_PRICE = { nord: 100, est: 350, sud: 100, ouest: 180, vip: 900 };
const BLOCKS = [
  { id: "A" }, { id: "B" }, { id: "C" }, { id: "D" },
];
const ROWS = 8;
const COLS = 12;
const SEATS_PER_SECTOR = BLOCKS.length * ROWS * COLS;
const VENUES = {
  mohammed: { sectors: { nord: 32, sud: 32, ouest: 26, est: 26 } },
  bernabeu: { sectors: { nord: 58, sud: 58, ouest: 50, est: 50 } },
  salle: { sectors: { nord: 8, sud: 8, ouest: 6, est: 6 } },
  court: { sectors: { nord: 4, sud: 4, ouest: 3, est: 3 } },
  octogone: { sectors: { nord: 8, sud: 8, ouest: 8, est: 8 } },
};

let matches = [];
const state = {
  screen: "auth",
  user: null,
  token: localStorage.getItem(TOKEN_KEY) || "",
  sport: "football",
  notice: "",
  draftId: "",
  boardFocus: "all",
  boardDays: 30,
  dashboard: null,
  ledger: null,
  prices: {
    football: { ...DEFAULT_PRICE },
    basket: { ...DEFAULT_PRICE },
    tennis: { ...DEFAULT_PRICE },
    ufc: { ...DEFAULT_PRICE },
  },
};

const app = document.getElementById("app");

function esc(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

function setSession(token, user) {
  state.token = token || "";
  state.user = user || null;
  if (token) localStorage.setItem(TOKEN_KEY, token);
  else localStorage.removeItem(TOKEN_KEY);
}

async function api(path, options = {}) {
  const headers = {
    "Content-Type": "application/json",
    ...(options.headers || {}),
  };
  if (state.token) headers.Authorization = `Bearer ${state.token}`;
  const res = await fetch(path, { ...options, headers });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.error || "Le serveur n'a pas répondu.");
  return data;
}

function matchById(id) {
  return matches.find((m) => m.id === id);
}

function visibleMatches() {
  return matches.filter((m) => (m.sport || "football") === state.sport);
}

function priceFor(sport, standId) {
  const table = state.prices[sport] || DEFAULT_PRICE;
  const value = Number(table[standId]);
  return Number.isFinite(value) ? value : DEFAULT_PRICE[standId] || 0;
}

function sportMeta(id) {
  const map = {
    football: { crumb: "Football", tag: "Botola", place: "Stade Mohammed V · Casablanca" },
    basket: { crumb: "Basket", tag: "Nationale 1", place: "Salle Ibn Yassine · Rabat" },
    tennis: { crumb: "Tennis", tag: "Circuit", place: "Court Central · Casablanca" },
    ufc: { crumb: "UFC", tag: "Fight Night", place: "Octogone · Casablanca" },
  };
  return map[id] || map.football;
}

function venueOf(match) {
  const place = (match?.place || "").toLowerCase();
  if (place.includes("bernab")) return VENUES.bernabeu;
  if ((match?.sport || state.sport) === "basket") return VENUES.salle;
  if ((match?.sport || state.sport) === "tennis") return VENUES.court;
  if ((match?.sport || state.sport) === "ufc") return VENUES.octogone;
  return VENUES.mohammed;
}

function sectorTotal(standId, match) {
  return venueOf(match).sectors[standId] || 0;
}

function seatKey(standId, sector, block, row, col) {
  return `${standId}:${sector}:${block}:${row}:${col}`;
}

function dh(value) {
  return new Intl.NumberFormat("fr-FR").format(value);
}

function ticketPrice(row) {
  if (row.price != null) return Number(row.price);
  const sport = matchById(row.matchId)?.sport || "football";
  return priceFor(sport, row.vip ? "vip" : row.standId);
}

async function loadMatches() {
  matches = await api("/api/matches");
}

async function loadPrices() {
  try {
    const catalog = await api("/api/prices");
    state.prices = { ...state.prices, ...catalog };
  } catch (error) {
    state.notice = state.notice || "Prix locaux.";
  }
}

function topbar(crumb) {
  return `
    <header class="top admin-top">
      <button class="back" data-act="home" type="button" aria-label="Accueil admin">←</button>
      <span class="brand">GRADIN</span>
      <span class="crumb">${esc(crumb)}</span>
      <span class="spacer"></span>
      <span class="user-chip">${esc(state.user?.name || "Admin")}</span>
    </header>
  `;
}

function renderAuth() {
  return `
    <section class="screen intro auth-screen">
      <p class="venue-name in">Administration</p>
      <div class="sheet">
        <p class="eyebrow">Gradin Admin</p>
        <h1>Connexion</h1>
        <p class="lede">Gérez les matchs, les tarifs et les ventes. Même thème que l’espace client.</p>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        <form class="match-form auth-form" onsubmit="return false">
          <label>E-mail<input id="a-email" type="email" value="admin@gradin.ma" autocomplete="username" /></label>
          <label>Mot de passe<input id="a-password" type="password" placeholder="8 caractères minimum" autocomplete="current-password" /></label>
          <div class="done-actions">
            <button class="solid" data-act="login" type="button">Se connecter</button>
            <a class="ghost" href="/">Espace client</a>
          </div>
        </form>
      </div>
    </section>
  `;
}

function renderHome() {
  return `
    <section class="screen admin console-home">
      ${topbar("Pilotage")}
      <div class="admin-wrap console-wrap">
        <div class="console-head">
          <div>
            <p class="eyebrow">Espace administrateur</p>
            <h1>Pilotage GRADIN</h1>
            <p class="lede">Choisissez un sport pour gérer les matchs et les tarifs, ou ouvrez la console analytics.</p>
          </div>
          <div class="period-switch">
            <button class="ghost" data-act="logout" type="button">Déconnexion</button>
            <a class="ghost" href="/">Site client</a>
            <button class="solid" data-act="board" type="button">Console analytics</button>
          </div>
        </div>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        <div class="admin-sport-grid">
          ${SPORTS.map((sport) => `
            <button class="admin-sport-card" data-act="sport" data-id="${sport.id}" type="button">
              <span class="mark">${esc(sport.name.slice(0, 1))}</span>
              <strong>${esc(sport.name)}</strong>
              <em>Matchs & prix</em>
            </button>
          `).join("")}
        </div>
      </div>
    </section>
  `;
}

function renderAdmin() {
  const editing = matches.find((match) => match.id === state.draftId);
  const meta = sportMeta(state.sport);
  const draft = editing || {
    id: "",
    tag: meta.tag,
    home: "",
    away: "",
    when: "",
    place: meta.place,
  };
  return `
    <section class="screen admin">
      ${topbar(meta.crumb)}
      <div class="admin-wrap console-wrap">
        <div class="console-head">
          <div>
            <p class="eyebrow">Base de données</p>
            <h1>${editing ? "Modifier le match" : "Nouveau match"}</h1>
          </div>
          <div class="period-switch">
            <button class="ghost" data-act="board" type="button">Console analytics</button>
            <button class="ghost" data-act="home" type="button">Changer de sport</button>
          </div>
        </div>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        <form class="match-form price-form console-card" onsubmit="return false">
          <p class="eyebrow">Prix des billets · ${esc(meta.crumb)}</p>
          <div class="price-grid">
            ${[...STANDS.map((stand) => ({ id: stand.id, name: stand.name })), { id: "vip", name: "Loge VIP" }].map((row) => `
              <label>${esc(row.name)}
                <input id="p-${row.id}" type="number" min="0" step="1" value="${priceFor(state.sport, row.id)}" />
              </label>
            `).join("")}
          </div>
          <button class="solid" data-act="save-prices" type="button">Enregistrer les prix</button>
        </form>
        <form class="match-form console-card" onsubmit="return false">
          <input id="m-id" type="hidden" value="${esc(draft.id)}" />
          <label>Compétition<input id="m-tag" value="${esc(draft.tag)}" /></label>
          <label>Équipe domicile<input id="m-home" value="${esc(draft.home)}" placeholder="Nom de l'équipe" /></label>
          <label>Équipe extérieur<input id="m-away" value="${esc(draft.away)}" placeholder="Nom de l'équipe" /></label>
          <label>Date et heure<input id="m-when" value="${esc(draft.when)}" placeholder="Jour · heure" /></label>
          <label>Stade<input id="m-place" value="${esc(draft.place)}" /></label>
          <div class="done-actions">
            <button class="solid" data-act="save-match" type="button">${editing ? "Enregistrer" : "Créer le match"}</button>
            ${editing ? `<button class="ghost" data-act="new-match" type="button">Annuler</button>` : ""}
          </div>
        </form>
        <div class="admin-list console-card">
          ${visibleMatches().map((match) => `
            <article class="admin-row">
              <div>
                <span class="tag">${esc(match.tag)}</span>
                <strong>${esc(match.home)} — ${esc(match.away)}</strong>
                <em>${esc(match.when)} · ${esc(match.place)}</em>
              </div>
              <div>
                <button class="ghost" data-act="edit-match" data-id="${esc(match.id)}" type="button">Modifier</button>
                <button class="ghost danger" data-act="delete-match" data-id="${esc(match.id)}" type="button">Supprimer</button>
              </div>
            </article>
          `).join("")}
        </div>
      </div>
    </section>
  `;
}

let salesChart = null;
let sportChart = null;

function money(value) {
  return `${dh(Math.round(Number(value) || 0))} <small>DH</small>`;
}

function renderBoard() {
  const dash = state.dashboard;
  const stats = dash?.stats;
  const days = state.boardDays;
  const periods = [
    [7, "7 jours"],
    [14, "14 jours"],
    [30, "30 jours"],
    [90, "90 jours"],
  ];
  if (!stats) {
    return `
      <section class="screen board console">
        ${topbar("Console d'administration")}
        <div class="board-wrap">
          <p class="lede">Chargement des indicateurs…</p>
          ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        </div>
      </section>
    `;
  }

  const sales = dash.salesBreakdown || { total: 0, vip: 0, standard: 0, vip_share: 0, stands: {} };
  const top = dash.topEvents || [];
  const orders = dash.recentOrders || [];
  const users = dash.recentUsers || [];
  const timelineOrders = (dash.salesTimeline?.orders || []).reduce((sum, n) => sum + n, 0);

  return `
    <section class="screen board console">
      ${topbar("Console d'administration")}
      <div class="board-wrap console-wrap">
        <div class="console-head">
          <div>
            <p class="eyebrow">Supervision plateforme & analytics</p>
            <h1>Console d'Administration</h1>
            <p class="lede">Gouvernance générale, suivi du chiffre d’affaires et occupation des tribunes.</p>
          </div>
          <div class="period-switch">
            <span>Période</span>
            ${periods.map(([value, label]) => `
              <button class="ghost ${days === value ? "on" : ""}" data-act="board-days" data-days="${value}" type="button">${label}</button>
            `).join("")}
            <button class="ghost" data-act="board-refresh" type="button">Actualiser</button>
          </div>
        </div>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}

        <div class="kpi-grid">
          <article class="kpi-card lead">
            <em>Chiffre d’affaires global</em>
            <strong>${money(stats.financial.total_revenue)}</strong>
            <div class="kpi-foot">
              <span>Ce mois : <b>${dh(Math.round(stats.financial.revenue_this_month))} DH</b></span>
              <span>Panier : <b>${dh(Math.round(stats.financial.average_order_value))} DH</b></span>
            </div>
          </article>
          <article class="kpi-card">
            <em>Comptes</em>
            <strong>${dh(stats.users.total)}</strong>
            <div class="kpi-foot">
              <span>Clients : <b>${stats.users.customers}</b></span>
              <span>Admins : <b>${stats.users.admins}</b></span>
            </div>
          </article>
          <article class="kpi-card">
            <em>Matchs</em>
            <strong>${dh(stats.events.total)}</strong>
            <div class="kpi-foot">
              <span>Football : <b>${stats.events.football}</b></span>
              <span>Autres sports : <b>${stats.events.basket + stats.events.tennis + stats.events.ufc}</b></span>
            </div>
          </article>
          <article class="kpi-card">
            <em>Billetterie</em>
            <strong>${dh(stats.tickets.total_issued)} <small>émis</small></strong>
            <div class="kpi-foot">
              <span>VIP : <b>${stats.reservations.vip}</b></span>
              <span>Occupation : <b>${stats.tickets.fill_rate}%</b></span>
            </div>
          </article>
        </div>

        <div class="console-grid charts">
          <article class="console-card wide">
            <header>
              <div>
                <h2>Évolution des recettes & commandes</h2>
                <p>Tendance quotidienne sur les ${days} derniers jours</p>
              </div>
              <span class="chip-count">${timelineOrders} billet(s)</span>
            </header>
            <div class="chart-box"><canvas id="salesTimelineChart"></canvas></div>
          </article>
          <article class="console-card">
            <header>
              <div>
                <h2>Ventes par sport</h2>
                <p>Chiffre d’affaires par type d’événement</p>
              </div>
            </header>
            <div class="chart-box doughnut"><canvas id="sportBreakdownChart"></canvas></div>
          </article>
        </div>

        <div class="console-grid lists">
          <article class="console-card wide">
            <header>
              <div>
                <h2>Top matchs</h2>
                <p>Classés par recettes puis fréquentation</p>
              </div>
              <button class="text-link" data-act="home" type="button">Gérer les matchs</button>
            </header>
            <table class="console-table">
              <thead>
                <tr><th>Match</th><th>Sport</th><th>Places</th><th>Recette</th></tr>
              </thead>
              <tbody>
                ${top.length === 0 ? `<tr><td colspan="4">Aucun match avec des ventes pour le moment.</td></tr>` : top.map((evt) => `
                  <tr>
                    <td>
                      <strong>${esc(evt.title)}</strong>
                      <small>${esc(evt.tag)} — ${esc(evt.place)}</small>
                    </td>
                    <td>${esc(evt.sport)}</td>
                    <td>${evt.tickets_sold_count}</td>
                    <td>${dh(Math.round(evt.total_revenue))} DH</td>
                  </tr>
                `).join("")}
              </tbody>
            </table>
          </article>
          <article class="console-card">
            <header>
              <div>
                <h2>Répartition des ventes</h2>
                <p>Loge VIP et tribunes, sans paiement bancaire réel</p>
              </div>
            </header>
            <div class="share-bar">
              <div class="share-head"><span>Part VIP</span><b>${sales.vip_share}%</b></div>
              <div class="share-track"><i style="width:${Math.min(100, sales.vip_share)}%"></i></div>
            </div>
            <div class="mini-kpis">
              <div><em>Standard</em><b>${sales.standard}</b></div>
              <div><em>VIP</em><b>${sales.vip}</b></div>
              <div><em>Total</em><b>${sales.total}</b></div>
            </div>
            <ul class="stand-list">
              <li>Nord <b>${sales.stands?.nord ?? 0}</b></li>
              <li>Honneur <b>${sales.stands?.est ?? 0}</b></li>
              <li>Sud <b>${sales.stands?.sud ?? 0}</b></li>
              <li>Ouest <b>${sales.stands?.ouest ?? 0}</b></li>
            </ul>
          </article>
        </div>

        <div class="console-grid lists">
          <article class="console-card wide">
            <header>
              <div>
                <h2>Derniers billets</h2>
                <p>Commandes les plus récentes</p>
              </div>
            </header>
            <table class="console-table">
              <thead>
                <tr><th>Code</th><th>Client</th><th>Match</th><th>Montant</th><th>Statut</th></tr>
              </thead>
              <tbody>
                ${orders.length === 0 ? `<tr><td colspan="5">Aucune commande enregistrée.</td></tr>` : orders.map((order) => `
                  <tr>
                    <td>${esc(order.code)}</td>
                    <td>${esc(order.client)}</td>
                    <td>${esc(order.event)}</td>
                    <td>${dh(order.amount)} DH</td>
                    <td><span class="status-pill">${order.vip ? "VIP" : "Confirmé"}</span></td>
                  </tr>
                `).join("")}
              </tbody>
            </table>
          </article>
          <article class="console-card">
            <header>
              <div>
                <h2>Dernières inscriptions</h2>
                <p>Comptes clients récents</p>
              </div>
            </header>
            <div class="user-feed">
              ${users.length === 0 ? `<p class="lede">Aucun client inscrit.</p>` : users.map((user) => `
                <div class="user-row">
                  <span class="avatar">${esc((user.name || "?").slice(0, 1).toUpperCase())}</span>
                  <div>
                    <strong>${esc(user.name)}</strong>
                    <small>${esc(user.email)}</small>
                  </div>
                  <em>${esc(user.role)}</em>
                </div>
              `).join("")}
            </div>
          </article>
        </div>
      </div>
    </section>
  `;
}

function destroyCharts() {
  if (salesChart) { salesChart.destroy(); salesChart = null; }
  if (sportChart) { sportChart.destroy(); sportChart = null; }
}

function drawDashboardCharts() {
  destroyCharts();
  if (state.screen !== "board" || !state.dashboard || typeof Chart === "undefined") return;
  const timeline = state.dashboard.salesTimeline || { labels: [], revenue: [], orders: [] };
  const sports = state.dashboard.categoryBreakdown || { labels: [], revenue: [] };
  const timelineCanvas = document.getElementById("salesTimelineChart");
  const sportCanvas = document.getElementById("sportBreakdownChart");
  if (timelineCanvas) {
    const ctx = timelineCanvas.getContext("2d");
    const gradient = ctx.createLinearGradient(0, 0, 0, 280);
    gradient.addColorStop(0, "rgba(198, 163, 106, 0.38)");
    gradient.addColorStop(1, "rgba(198, 163, 106, 0)");
    salesChart = new Chart(ctx, {
      type: "line",
      data: {
        labels: timeline.labels,
        datasets: [
          {
            label: "Recettes (DH)",
            data: timeline.revenue,
            borderColor: "#c6a36a",
            backgroundColor: gradient,
            borderWidth: 2.4,
            fill: true,
            tension: 0.35,
            yAxisID: "y",
          },
          {
            label: "Billets",
            data: timeline.orders,
            borderColor: "#e8d3a4",
            borderDash: [4, 4],
            borderWidth: 2,
            tension: 0.2,
            yAxisID: "y1",
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { labels: { color: "rgba(244,239,230,0.7)" } } },
        scales: {
          x: { ticks: { color: "rgba(244,239,230,0.45)" }, grid: { color: "rgba(244,239,230,0.08)" } },
          y: { ticks: { color: "rgba(244,239,230,0.7)" }, grid: { color: "rgba(244,239,230,0.08)" } },
          y1: { position: "right", ticks: { color: "#e8d3a4", stepSize: 1 }, grid: { drawOnChartArea: false } },
        },
      },
    });
  }
  if (sportCanvas) {
    sportChart = new Chart(sportCanvas.getContext("2d"), {
      type: "doughnut",
      data: {
        labels: sports.labels,
        datasets: [{
          data: sports.revenue.some((v) => v > 0) ? sports.revenue : [1, 1, 1, 1],
          backgroundColor: ["#c6a36a", "#6e3832", "#5e7068", "#efe6d6"],
          borderColor: "#090908",
          borderWidth: 2,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: "62%",
        plugins: { legend: { position: "bottom", labels: { color: "rgba(244,239,230,0.7)" } } },
      },
    });
  }
}

function render() {
  const view = {
    auth: renderAuth,
    home: renderHome,
    admin: renderAdmin,
    board: renderBoard,
  }[state.screen];
  app.innerHTML = view();
  if (state.screen === "board") drawDashboardCharts();
  else destroyCharts();
}

async function login() {
  const email = document.getElementById("a-email")?.value.trim() || "";
  const password = document.getElementById("a-password")?.value || "";
  try {
    const data = await api("/api/admin/login", { method: "POST", body: JSON.stringify({ email, password }) });
    setSession(data.token, data.user);
    state.notice = "";
    await Promise.all([loadMatches(), loadPrices()]);
    await openBoard();
  } catch (error) {
    state.notice = error.message;
    render();
  }
}

async function logout() {
  try {
    if (state.token) await api("/api/admin/logout", { method: "POST", body: "{}" });
  } catch (error) { /* ignore */ }
  setSession("", null);
  state.screen = "auth";
  state.notice = "";
  render();
}

function readDraft() {
  return {
    id: document.getElementById("m-id").value,
    tag: document.getElementById("m-tag").value.trim(),
    home: document.getElementById("m-home").value.trim(),
    away: document.getElementById("m-away").value.trim(),
    when: document.getElementById("m-when").value.trim(),
    place: document.getElementById("m-place").value.trim(),
    sport: state.sport || "football",
  };
}

async function savePrices() {
  const sport = state.sport || "football";
  const prices = {};
  for (const id of ["nord", "est", "sud", "ouest", "vip"]) {
    prices[id] = Number(document.getElementById(`p-${id}`).value);
  }
  try {
    state.prices = await api("/api/prices", { method: "PUT", body: JSON.stringify({ sport, prices }) });
    state.notice = "Prix enregistrés pour ce sport.";
  } catch (error) {
    state.notice = error.message;
  }
  render();
}

async function saveMatch() {
  const draft = readDraft();
  try {
    if (draft.id) {
      await api(`/api/matches/${encodeURIComponent(draft.id)}`, { method: "PUT", body: JSON.stringify(draft) });
    } else {
      await api("/api/matches", { method: "POST", body: JSON.stringify(draft) });
    }
    state.draftId = "";
    state.notice = "Match enregistré.";
    await loadMatches();
  } catch (error) {
    state.notice = error.message;
  }
  render();
}

async function deleteMatch(id) {
  const match = matchById(id);
  const label = match ? `${match.home} — ${match.away}` : "ce match";
  if (!window.confirm(`Supprimer ${label} ? Les billets liés seront aussi effacés.`)) return;
  try {
    await api(`/api/matches/${encodeURIComponent(id)}`, { method: "DELETE" });
    if (state.draftId === id) state.draftId = "";
    state.notice = "Match supprimé.";
    await loadMatches();
  } catch (error) {
    state.notice = error.message;
  }
  render();
}

async function openBoard() {
  state.screen = "board";
  state.notice = "";
  render();
  try {
    state.dashboard = await api(`/api/admin/dashboard?days=${state.boardDays}`);
  } catch (error) {
    state.notice = error.message;
    state.dashboard = null;
  }
  render();
}

app.addEventListener("click", (event) => {
  const target = event.target.closest("[data-act]");
  if (!target || target.disabled) return;
  const act = target.dataset.act;
  if (act === "login") return login();
  if (act === "logout") return logout();
  if (act === "home") {
    state.screen = "home";
    state.notice = "";
    return render();
  }
  if (act === "sport") {
    state.sport = target.dataset.id;
    state.draftId = "";
    state.notice = "";
    state.screen = "admin";
    return loadMatches().then(render);
  }
  if (act === "board") return openBoard();
  if (act === "board-refresh") return openBoard();
  if (act === "board-days") {
    state.boardDays = Number(target.dataset.days) || 30;
    return openBoard();
  }
  if (act === "new-match") {
    state.draftId = "";
    state.notice = "";
    return render();
  }
  if (act === "edit-match") {
    state.draftId = target.dataset.id;
    state.notice = "";
    return render();
  }
  if (act === "save-match") return saveMatch();
  if (act === "save-prices") return savePrices();
  if (act === "delete-match") return deleteMatch(target.dataset.id);
});

async function boot() {
  if (!state.token) {
    state.screen = "auth";
    render();
    return;
  }
  try {
    const data = await api("/api/admin/me");
    state.user = data.user;
    await Promise.all([loadMatches(), loadPrices()]);
    await openBoard();
  } catch (error) {
    setSession("", null);
    state.screen = "auth";
    render();
  }
}

boot();
