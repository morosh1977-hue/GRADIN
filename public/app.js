/*
 * GRADIN — interface (app.js)
 * Page unique : chaque écran est dessiné en HTML selon state.screen.
 * Les données (matchs, prix, billets) viennent de l'API PHP / MySQL.
 * Aucun paiement réel : la confirmation enregistre seulement la place.
 */
const SPORTS = [
  { id: "football", name: "Football", note: "Ouvert", open: true },
  { id: "basket", name: "Basket", note: "Ouvert", open: true },
  { id: "tennis", name: "Tennis", note: "Ouvert", open: true },
  { id: "ufc", name: "UFC", note: "Ouvert", open: true },
];

/* Matchs de secours, affichés seulement si l'API est injoignable. */
const SEED_MATCHES = [
  {
    id: "derby",
    tag: "Derby",
    home: "Wydad AC",
    away: "Raja CA",
    when: "Dimanche 13 décembre · 20:00",
    place: "Stade Mohammed V · Casablanca",
  },
  {
    id: "fus",
    tag: "Botola",
    home: "FAR Rabat",
    away: "FUS Rabat",
    when: "Samedi 19 décembre · 18:00",
    place: "Stade Mohammed V · Casablanca",
  },
  {
    id: "berkane",
    tag: "Botola",
    home: "RS Berkane",
    away: "Maghreb de Fès",
    when: "Dimanche 27 décembre · 16:00",
    place: "Stade Mohammed V · Casablanca",
  },
];

/* Quatre tribunes. Le prix affiché ici est le défaut ; le tarif réel vient de la base. */
const STANDS = [
  { id: "nord", name: "Tribune Nord", price: 100, gate: "N2", angle: -Math.PI / 2, span: 0.78, color: "#6e3832", photo: "assets/stand-nord.jpg" },
  { id: "est", name: "Tribune Honneur", price: 350, gate: "E1", angle: 0, span: 0.48, color: "#c6a36a", photo: "assets/stand-est.jpg" },
  { id: "sud", name: "Tribune Sud", price: 100, gate: "S2", angle: Math.PI / 2, span: 0.78, color: "#4a3b32", photo: "assets/stand-sud.jpg" },
  { id: "ouest", name: "Tribune Ouest", price: 180, gate: "O1", angle: Math.PI, span: 0.48, color: "#2f403b", photo: "assets/stand-ouest.jpg" },
];

/* Quatre blocs de sièges dessinés dans un secteur. */
const BLOCKS = [
  { id: "A", name: "Bloc A", tint: "#7a3a34" },
  { id: "B", name: "Bloc B", tint: "#c6a36a" },
  { id: "C", name: "Bloc C", tint: "#efe6d6" },
  { id: "D", name: "Bloc D", tint: "#5e7068" },
];

/* Grille d'un bloc : 8 rangs × 12 sièges. Un secteur = 4 blocs = 384 places. */
const ROWS = 8;
const COLS = 12;
const VIP_PRICE = 900;
const DEFAULT_PRICE = { nord: 100, est: 350, sud: 100, ouest: 180, vip: VIP_PRICE };
const SEATS_PER_SECTOR = BLOCKS.length * ROWS * COLS;

/* Nombre de secteurs par tribune, selon le lieu du match. */
const VENUES = {
  mohammed: {
    name: "Stade Mohammed V",
    sectors: { nord: 32, sud: 32, ouest: 26, est: 26 },
  },
  bernabeu: {
    name: "Santiago Bernabéu",
    sectors: { nord: 58, sud: 58, ouest: 50, est: 50 },
  },
  salle: {
    name: "Salle Ibn Yassine",
    sectors: { nord: 8, sud: 8, ouest: 6, est: 6 },
  },
  court: {
    name: "Court Central",
    sectors: { nord: 4, sud: 4, ouest: 3, est: 3 },
  },
  octogone: {
    name: "Octogone",
    sectors: { nord: 8, sud: 8, ouest: 8, est: 8 },
  },
};

/* Liste courante des matchs, remplacée par GET /api/matches au démarrage. */
let matches = SEED_MATCHES.slice();

/* État de l'écran : sport, match, tribune, secteur, siège, et les prix chargés. */
const TOKEN_KEY = "gradin_client_token";

const state = {
  screen: "auth",
  authMode: "login",
  user: null,
  token: localStorage.getItem(TOKEN_KEY) || "",
  sport: "football",
  match: null,
  stand: null,
  sector: null,
  seat: null,
  vip: false,
  booked: [],
  code: "",
  ticketId: null,
  passUrl: "",
  emailSent: false,
  bookedEmail: "",
  notice: "",
  myTickets: [],
  prices: {
    football: { ...DEFAULT_PRICE },
    basket: { ...DEFAULT_PRICE },
    tennis: { ...DEFAULT_PRICE },
    ufc: { ...DEFAULT_PRICE },
  },
};

/* Minuteur de la descente vers la tribune, avant l'écran des secteurs. */
let flyTimer = 0;

/* Racine dans laquelle chaque écran est injecté. */
const app = document.getElementById("app");

/* Empreinte stable d'un texte. Sert à dessiner un code-barres différent par billet. */
function hash(str) {
  let h = 2166136261;
  for (let i = 0; i < str.length; i++) {
    h ^= str.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return h >>> 0;
}

/* Retrouve une tribune (nord, est, sud, ouest) par son identifiant. */
function standById(id) {
  return STANDS.find((s) => s.id === id);
}

/* Choisit la jauge du lieu : octogone, court, salle, Bernabéu ou Mohammed V. */
function venueOf(match) {
  const place = (match?.place || "").toLowerCase();
  if ((match?.sport || "") === "ufc" || place.includes("octogone")) return VENUES.octogone;
  if ((match?.sport || "") === "tennis" || place.includes("court")) return VENUES.court;
  if ((match?.sport || "") === "basket" || place.includes("salle")) return VENUES.salle;
  if (place.includes("bernab")) return VENUES.bernabeu;
  return VENUES.mohammed;
}

/* Textes de l'écran des matchs, adaptés au sport en cours. */
function sportCopy() {
  if (state.sport === "basket") {
    return {
      crumb: "Basket",
      eyebrow: "Basket · Nationale 1",
      lede: "La salle vient de la base. Choisissez une affiche, puis votre tribune.",
      tag: "Nationale 1",
      place: "Salle Ibn Yassine · Rabat",
      alt: "Salle vue du ciel",
    };
  }
  if (state.sport === "ufc") {
    return {
      crumb: "UFC",
      eyebrow: "UFC · Fight Night",
      lede: "L'octogone vient de la base. Choisissez une affiche, puis votre tribune.",
      tag: "Fight Night",
      place: "Octogone · Casablanca",
      alt: "Octogone vu du ciel",
    };
  }
  if (state.sport === "tennis") {
    return {
      crumb: "Tennis",
      eyebrow: "Tennis · Circuit",
      lede: "Le court vient de la base. Choisissez une affiche, puis votre tribune.",
      tag: "Circuit",
      place: "Court Central · Casablanca",
      alt: "Court vu du ciel",
    };
  }
  return {
    crumb: "Football",
    eyebrow: "Football · Botola",
    lede: "Les matchs viennent de la base. Choisissez une affiche, puis votre tribune.",
    tag: "Botola",
    place: "Stade Mohammed V · Casablanca",
    alt: "Stade vu du ciel",
  };
}

/* Ne garde que les matchs du sport choisi. */
function visibleMatches() {
  const sport = state.sport || "football";
  return matches.filter((match) => (match.sport || "football") === sport);
}

/* Photo aérienne du lieu, selon le sport. */
function courtImage() {
  if (state.sport === "basket") return "assets/arena.jpg?v=2";
  if (state.sport === "tennis") return "assets/court.jpg?v=4";
  if (state.sport === "ufc") return "assets/octagon.jpg?v=2";
  return "assets/stadium.jpg";
}

/* Photo rapprochée de la tribune, utilisée pendant la descente. */
function photoFor(stand) {
  const sport = activeSport();
  if (sport === "basket") return `assets/arena-${stand.id}.jpg?v=2`;
  if (sport === "tennis") return `assets/court-${stand.id}.jpg?v=4`;
  if (sport === "ufc") return `assets/octagon-${stand.id}.jpg?v=2`;
  return stand.photo;
}

/* Mot du terrain, selon le sport du match. */
function fieldToward() {
  const sport = activeSport();
  if (sport === "basket") return "Vers le parquet";
  if (sport === "tennis") return "Vers le court";
  if (sport === "ufc") return "Vers l'octogone";
  return "Vers la pelouse";
}

/* Nombre de secteurs de cette tribune dans ce lieu. */
function sectorTotal(standId, match) {
  return venueOf(match).sectors[standId] || 0;
}

/* Jauge totale : secteurs × 384 sièges, pour les quatre tribunes. */
function stadiumCapacity(match) {
  return STANDS.reduce((sum, stand) => sum + sectorTotal(stand.id, match) * SEATS_PER_SECTOR, 0);
}

/* Numéro de secteur sur deux chiffres, de 01 à n. */
function sectorCode(index) {
  return String(index).padStart(2, "0");
}

/* Retrouve un match déjà chargé, par son id. */
function matchById(id) {
  return matches.find((m) => m.id === id);
}

/* Appel JSON vers l'API. Envoie le Bearer token client s'il existe. */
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

/* Mémorise la session client dans le navigateur. */
function setSession(token, user) {
  state.token = token || "";
  state.user = user || null;
  if (token) localStorage.setItem(TOKEN_KEY, token);
  else localStorage.removeItem(TOKEN_KEY);
}

/* Charge le catalogue des prix. En cas d'échec, les tarifs par défaut restent affichés. */
async function loadPrices() {
  try {
    const catalog = await api("/api/prices");
    state.prices = { ...state.prices, ...catalog };
  } catch (error) {
    state.notice = state.notice || "Prix locaux. La base des tarifs est inaccessible.";
  }
}

/* Prix en DH d'une tribune ou de la loge, pour un sport. */
function priceFor(sport, standId) {
  const table = state.prices[sport] || DEFAULT_PRICE;
  const value = Number(table[standId]);
  return Number.isFinite(value) ? value : DEFAULT_PRICE[standId] || 0;
}

/* Sport du match ouvert, sinon le sport choisi sur l'accueil. */
function activeSport() {
  return matchById(state.match)?.sport || state.sport || "football";
}

/* Plus petit prix de tribune, affiché « dès … DH » sur la carte du match. */
function fromPrice(sport) {
  return Math.min(...STANDS.map((stand) => priceFor(sport || state.sport || "football", stand.id)));
}

/* Remplace la liste locale par les matchs MySQL. */
async function loadMatches() {
  try {
    matches = await api("/api/matches");
  } catch (error) {
    state.notice = "Base inaccessible. Les matchs affichés sont locaux.";
  }
}

/* Mémorise les places déjà prises de ce match, sous forme de clés. */
async function loadReservations(matchId) {
  const rows = await api(`/api/matches/${encodeURIComponent(matchId)}/reservations`);
  state.booked = rows.map((row) => seatKey(row.standId, row.sector, row.block, row.row, row.col));
}

/* Clé unique d'un siège : tribune:secteur:bloc:rang:siège. */
function seatKey(stand, sector, block, row, col) {
  return `${stand}:${sector}:${block}:${row}:${col}`;
}

/* Vrai si cette clé est déjà dans les réservations chargées. */
function isBooked(key) {
  return state.booked.includes(key);
}

/* Vrai si le siège du secteur courant est déjà vendu. */
function isTaken(standId, blockId, row, col) {
  return isBooked(seatKey(standId, state.sector, blockId, row, col));
}

/* Places restantes dans la tribune entière, ou dans un seul bloc. */
function seatsLeft(standId, blockId) {
  const match = matchById(state.match);
  if (!blockId) {
    const sold = state.booked.filter((key) => key.startsWith(`${standId}:`)).length;
    return sectorTotal(standId, match) * SEATS_PER_SECTOR - sold;
  }
  let free = 0;
  for (let r = 1; r <= ROWS; r++) {
    for (let c = 1; c <= COLS; c++) {
      if (!isTaken(standId, blockId, r, c)) free++;
    }
  }
  return free;
}

/* Places libres dans un secteur de 384 sièges. */
function sectorFree(standId, sector) {
  const prefix = `${standId}:${sector}:`;
  const sold = state.booked.filter((key) => key.startsWith(prefix)).length;
  return SEATS_PER_SECTOR - sold;
}

/* Prix du billet en cours : loge VIP ou tribune sélectionnée. */
function priceOf() {
  const sport = activeSport();
  if (state.vip) return priceFor(sport, "vip");
  return priceFor(sport, state.stand);
}

/* Échappe le texte avant de l'insérer dans le HTML. */
function esc(value) {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;");
}

/* Petite photo de chaque sport, affichée sur la carte. */
function sportThumb(id) {
  return `assets/sport-${id}.jpg`;
}

/* Vue aérienne. live=true ajoute les zones cliquables des tribunes. */
function stadiumPhoto(live) {
  const zones = live
    ? STANDS.map((stand) => {
        const label = stand.name.replace("Tribune ", "");
        return `<button class="stand stand-${stand.id}" data-act="stand" data-id="${stand.id}" aria-label="${esc(stand.name)}"><span>${esc(label)}</span></button>`;
      }).join("")
    : "";
  return `
    <div class="park ${live ? "live" : ""} venue-${esc(state.sport || "football")}">
      <div class="world">
        <img src="${courtImage()}" alt="${sportCopy().alt}" draggable="false" />
        ${zones}
      </div>
    </div>
  `;
}

/* Dessine 28 barres dont la largeur dépend de l'empreinte du billet. */
function barcode(seed) {
  let h = hash(seed);
  let html = "";
  for (let i = 0; i < 28; i++) {
    h = (Math.imul(h, 1664525) + 1013904223) >>> 0;
    const w = 1 + (h % 3);
    const on = h % 5 !== 0;
    html += `<i style="width:${w}px;opacity:${on ? 1 : 0}"></i>`;
  }
  return `<span class="barcode">${html}</span>`;
}

/* Vignette du billet : loge, ou vue depuis le siège. */
function miniView() {
  if (state.vip) {
    return `<div class="mini-view"><div class="mini-sky"></div><div class="mini-pitch"></div><div class="window-bar"></div><div class="mini-tag">Vue depuis la loge</div></div>`;
  }
  return `<div class="mini-view"><div class="mini-sky"></div><div class="mini-stand"></div><div class="mini-pitch"></div><div class="mini-tag">Vue depuis ce siège</div></div>`;
}

/* Billet affiché : le même dessin que le PDF téléchargé. */
function ticketMarkup() {
  const image = state.passUrl
    ? `<img class="pass-image" src="${esc(state.passUrl)}" alt="Billet GRADIN" />`
    : `<p class="pass-wait">Préparation du billet…</p>`;
  const keep = state.screen === "seats"
    ? `<div class="pass-actions"><button class="solid" data-act="keep" type="button">Garder ce siège</button></div>`
    : "";
  return `<div class="pass-sheet">${image}${keep}</div>`;
}

/* Charge une image de billet protégée par le jeton client. */
async function loadPass(url, options = {}) {
  const res = await fetch(url, {
    ...options,
    headers: {
      Authorization: `Bearer ${state.token}`,
      ...(options.headers || {}),
    },
  });
  if (!res.ok) throw new Error("Billet indisponible.");
  const blob = await res.blob();
  if (state.passUrl) URL.revokeObjectURL(state.passUrl);
  state.passUrl = URL.createObjectURL(blob);
}

/* Aperçu du billet de la place choisie, avant confirmation. */
async function loadSeatPass() {
  const stand = standById(state.stand);
  const seat = state.seat;
  if (!stand || !seat || !state.match) return;
  try {
    await loadPass("/api/tickets/preview", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        matchId: state.match,
        standId: stand.id,
        block: seat.block,
        row: String(seat.row),
        col: String(seat.col),
        vip: false,
      }),
    });
    if (state.screen === "seats" && state.seat === seat) render();
  } catch (error) {
    state.notice = error.message;
    if (state.screen === "seats") render();
  }
}

/* Image du billet confirmé, identique au fichier téléchargé. */
async function loadBookedPass(id) {
  try {
    await loadPass(`/api/tickets/${id}/image`);
    if (state.screen === "done" && state.ticketId === id) render();
  } catch (error) {
    state.notice = error.message;
    if (state.screen === "done") render();
  }
}

/* Bandeau haut : marque GRADIN, fil d'Ariane, et bouton retour si besoin. */
function topbar(crumb, back) {
  return `
    <header class="top">
      ${back ? `<button class="back" data-act="back" aria-label="Retour">←</button>` : `<span class="brand">GRADIN</span>`}
      ${back ? `<span class="brand">GRADIN</span>` : ""}
      <span class="crumb">${crumb}</span>
      <span class="spacer"></span>
    </header>
  `;
}

/* Photo par défaut de l'accueil, puis photo du sport survolé. */
const DEFAULT_VENUE = { src: "assets/login-bg.jpg", alt: "Complexe sportif la nuit", name: "Tous les sports" };
const VENUE_PREVIEW = {
  football: { src: "assets/stadium.jpg", alt: "Stade vu du ciel", name: "Football" },
  basket: { src: "assets/arena.jpg?v=2", alt: "Salle vue du ciel", name: "Basket" },
  tennis: { src: "assets/court.jpg?v=4", alt: "Court vu du ciel", name: "Tennis" },
  ufc: { src: "assets/octagon.jpg?v=2", alt: "Octogone vu du ciel", name: "UFC" },
};

/* Sans survol : photo de nuit. Au survol : photo du sport. */
function previewVenue(id) {
  const park = document.querySelector(".park.preview");
  const sport = VENUE_PREVIEW[id] ? id : "default";
  const venue = VENUE_PREVIEW[id] || DEFAULT_VENUE;
  if (!park) return;
  park.querySelectorAll("img").forEach((img) => img.classList.toggle("is-on", img.dataset.sport === sport));
  const caption = park.querySelector(".venue-name");
  if (!caption) return;
  caption.textContent = venue.name;
  caption.classList.remove("in");
  void caption.offsetWidth;
  caption.classList.add("in");
}

/* Écran connexion / inscription client. */
function renderAuth() {
  const login = state.authMode === "login";
  return `
    <section class="screen intro auth-screen">
      <p class="venue-name in">Espace client</p>
      <div class="sheet">
        <p class="eyebrow">Gradin</p>
        <h1>${login ? "Connexion" : "Créer un compte"}</h1>
        <p class="lede">${login
          ? "Connectez-vous pour réserver votre place et télécharger votre billet PDF."
          : "E-mail unique et mot de passe d’au moins 8 caractères."}</p>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        <form class="match-form auth-form" onsubmit="return false">
          ${login ? "" : `<label>Nom<input id="a-name" autocomplete="name" placeholder="Votre nom" /></label>`}
          <label>E-mail<input id="a-email" type="email" autocomplete="email" placeholder="vous@exemple.ma" /></label>
          <label>Mot de passe<input id="a-password" type="password" autocomplete="${login ? "current-password" : "new-password"}" placeholder="8 caractères minimum" /></label>
          <div class="done-actions">
            <button class="solid" data-act="${login ? "login" : "register"}" type="button">${login ? "Se connecter" : "S'inscrire"}</button>
            <button class="ghost" data-act="toggle-auth" type="button">${login ? "Créer un compte" : "J'ai déjà un compte"}</button>
          </div>
        </form>
        <!-- <p class="auth-aside"><a class="text-link" href="/admin">Espace administrateur</a></p> -->
      </div>
    </section>
  `;
}

/* Écran d'accueil : choix du sport, photo du lieu à droite. */
function renderSport() {
  return `
    <section class="screen intro sport-screen">
      <div class="park preview">
        <div class="world">
          <img data-sport="default" class="is-on" src="${DEFAULT_VENUE.src}" alt="${esc(DEFAULT_VENUE.alt)}" draggable="false" />
          ${Object.entries(VENUE_PREVIEW).map(([id, venue]) => `
            <img data-sport="${id}" src="${venue.src}" alt="${esc(venue.alt)}" draggable="false" />
          `).join("")}
        </div>
        <p class="venue-name in">${esc(DEFAULT_VENUE.name)}</p>
      </div>
      <div class="sheet">
        <div class="sheet-links user-bar">
          <span class="user-chip">${esc(state.user?.name || "Client")}</span>
          <button class="text-link" data-act="my-tickets">Mes billets</button>
          <button class="text-link" data-act="logout">Déconnexion</button>
        </div>
        <p class="eyebrow">Gradin</p>
        <h1>Choisissez le sport.</h1>
        <p class="lede">Survolez un sport pour voir son lieu, puis choisissez votre match.</p>
        <div class="sports">
          ${SPORTS.map((sport) => `
            <button class="sport-card ${sport.open ? "open" : ""}" data-act="sport" data-id="${sport.id}" ${sport.open ? "" : "disabled"}>
              <span class="mark"><img src="${sportThumb(sport.id)}" alt="" /></span>
              <span><strong>${esc(sport.name)}</strong><br><em>${esc(sport.note)}</em></span>
            </button>
          `).join("")}
        </div>
      </div>
    </section>
  `;
}

/* Liste des matchs du sport, avec le prix d'entrée le plus bas. */
function renderMatches() {
  return `
    <section class="screen intro">
      ${stadiumPhoto(false)}
      <div class="sheet">
        ${topbar(sportCopy().crumb, true)}
        <p class="eyebrow">${sportCopy().eyebrow}</p>
        <h1>Quel match ?</h1>
        <p class="lede">${sportCopy().lede}</p>
        <div class="sheet-links user-bar">
          <button class="text-link" data-act="my-tickets">Mes billets</button>
          <button class="text-link" data-act="logout">Déconnexion</button>
        </div>
        <div class="matches">
          ${visibleMatches().map((match) => `
            <button class="match-card" data-act="match" data-id="${match.id}">
              <span class="tag">${esc(match.tag)}</span>
              <span class="from">dès ${fromPrice()}<small>DH</small></span>
              <span class="teams">${esc(match.home)} — ${esc(match.away)}</span>
              <span class="when">${esc(match.when)} · ${esc(match.place)}</span>
            </button>
          `).join("")}
        </div>
      </div>
    </section>
  `;
}

/* Écran admin : tarifs du sport en cours, puis création, modification et suppression des matchs. */
function renderAdmin() {
  const editing = matches.find((match) => match.id === state.draftId);
  const draft = editing || {
    id: "",
    tag: sportCopy().tag,
    home: "",
    away: "",
    when: "",
    place: sportCopy().place,
  };
  return `
    <section class="screen admin">
      ${topbar("Gestion des matchs", true)}
      <div class="admin-wrap">
        <p class="eyebrow">Base de données</p>
        <button class="text-link" data-act="board">Tableau de bord</button>
        <h1>${editing ? "Modifier le match" : "Nouveau match"}</h1>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        <form class="match-form price-form" onsubmit="return false">
          <p class="eyebrow">Prix des billets · ${esc(sportCopy().crumb)}</p>
          <div class="price-grid">
            ${[...STANDS.map((stand) => ({ id: stand.id, name: stand.name })), { id: "vip", name: "Loge VIP" }].map((row) => `
              <label>${esc(row.name)}
                <input id="p-${row.id}" type="number" min="0" step="1" value="${priceFor(state.sport, row.id)}" />
              </label>
            `).join("")}
          </div>
          <button class="solid" data-act="save-prices" type="button">Enregistrer les prix</button>
        </form>
        <form class="match-form" onsubmit="return false">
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
        <div class="admin-list">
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

/* Formate un nombre à la française (espace des milliers). */
function dh(value) {
  return new Intl.NumberFormat("fr-FR").format(value);
}

/* Prix figé à la vente. S'il manque, on reprend le tarif actuel du catalogue. */
function ticketPrice(row) {
  if (row.price != null) return Number(row.price);
  const sport = matchById(row.matchId)?.sport || "football";
  return priceFor(sport, row.vip ? "vip" : row.standId);
}

/* Capacité, ventes et reste d'une tribune, bloc par bloc. */
function inventory(booked, standId, match) {
  const sectors = sectorTotal(standId, match);
  const capacity = sectors * SEATS_PER_SECTOR;
  const blocks = BLOCKS.map((block) => {
    let sold = 0;
    booked.forEach((key) => {
      const parts = key.split(":");
      if (parts[0] === standId && parts[2] === block.id) sold++;
    });
    return { id: block.id, free: sectors * ROWS * COLS - sold, sold };
  });
  const taken = blocks.reduce((sum, block) => sum + block.sold, 0);
  return { capacity, free: capacity - taken, taken, blocks, sectors };
}

/* Matchs pris en compte par le tableau de bord : tous, ou un seul. */
function boardScope() {
  if (state.boardFocus !== "all" && matchById(state.boardFocus)) {
    return matches.filter((match) => match.id === state.boardFocus);
  }
  return matches;
}

/* Agrège chiffre d'affaires, places restantes et ventes par tribune. */
function boardFigures() {
  const scope = boardScope();
  const ids = new Set(scope.map((match) => match.id));
  const rows = (state.ledger || []).filter((row) => ids.has(row.matchId));
  const byMatch = new Map(scope.map((match) => [match.id, []]));
  rows.forEach((row) => {
    if (byMatch.has(row.matchId)) byMatch.get(row.matchId).push(row);
  });

  const categories = STANDS.map((stand) => ({
    stand,
    sold: 0,
    vip: 0,
    revenue: 0,
    free: 0,
    taken: 0,
    capacity: 0,
  }));
  const catIndex = Object.fromEntries(categories.map((item, index) => [item.stand.id, index]));

  const matchRows = scope.map((match) => {
    const sales = byMatch.get(match.id) || [];
    const booked = new Set(sales.map((row) => seatKey(row.standId, row.sector, row.block, row.row, row.col)));
    const stands = STANDS.map((stand) => {
      const stock = inventory(booked, stand.id, match);
      const standSales = sales.filter((row) => row.standId === stand.id);
      const revenue = standSales.reduce((sum, row) => sum + ticketPrice(row), 0);
      const vip = standSales.filter((row) => row.vip).length;
      const bucket = categories[catIndex[stand.id]];
      bucket.sold += standSales.length;
      bucket.vip += vip;
      bucket.revenue += revenue;
      bucket.free += stock.free;
      bucket.taken += stock.taken;
      bucket.capacity += stock.capacity;
      return { stand, ...stock, sold: standSales.length, vip, revenue };
    });
    const revenue = stands.reduce((sum, item) => sum + item.revenue, 0);
    const sold = stands.reduce((sum, item) => sum + item.sold, 0);
    const free = stands.reduce((sum, item) => sum + item.free, 0);
    const taken = stands.reduce((sum, item) => sum + item.taken, 0);
    const capacity = stands.reduce((sum, item) => sum + item.capacity, 0);
    return { match, stands, revenue, sold, free, taken, capacity, vip: sales.filter((row) => row.vip).length };
  });

  const totals = matchRows.reduce(
    (sum, item) => {
      sum.revenue += item.revenue;
      sum.sold += item.sold;
      sum.free += item.free;
      sum.taken += item.taken;
      sum.capacity += item.capacity;
      sum.vip += item.vip;
      return sum;
    },
    { revenue: 0, sold: 0, free: 0, taken: 0, capacity: 0, vip: 0 }
  );
  return { categories, matchRows, totals, sales: rows };
}

/* Barre : part vendue, puis part déjà occupée sur le plan. */
function meter(sold, taken, capacity) {
  const soldWidth = capacity ? (sold / capacity) * 100 : 0;
  const heldWidth = capacity ? (Math.max(taken - sold, 0) / capacity) * 100 : 0;
  return `<span class="meter" aria-hidden="true"><i class="sold" style="width:${soldWidth}%"></i><i class="held" style="width:${heldWidth}%"></i></span>`;
}

/* Tableau de bord : CA, occupation, tribunes, dernières ventes, détail par match. */
function renderBoard() {
  const focus = state.boardFocus !== "all" && matchById(state.boardFocus) ? state.boardFocus : "all";
  const chips = `
    <div class="chips">
      <button class="chip ${focus === "all" ? "on" : ""}" data-act="board-focus" data-id="all" type="button">Tous les matchs</button>
      ${matches.map((match) => `
        <button class="chip ${focus === match.id ? "on" : ""}" data-act="board-focus" data-id="${esc(match.id)}" type="button">${esc(match.home)} — ${esc(match.away)}</button>
      `).join("")}
    </div>
  `;

  if (state.ledger === null) {
    return `
      <section class="screen board">
        ${topbar("Tableau de bord", true)}
        <div class="board-wrap">
          <p class="eyebrow">Gradin</p>
          <h1>La salle, en chiffres.</h1>
          <p class="lede">Lecture des matchs et des billets…</p>
        </div>
      </section>
    `;
  }

  const { categories, matchRows, totals, sales } = boardFigures();
  const rate = totals.capacity ? Math.round((totals.taken / totals.capacity) * 100) : 0;
  const basket = totals.sold ? Math.round(totals.revenue / totals.sold) : 0;
  const latest = sales.slice(0, 6);

  return `
    <section class="screen board">
      ${topbar("Tableau de bord", true)}
      <div class="board-wrap">
        <div class="board-head">
          <div>
            <p class="eyebrow">Gradin · Salle</p>
            <h1>La salle, en chiffres.</h1>
            <p class="lede">Chiffre d’affaires des billets confirmés, et places restantes par tribune, comme sur le plan du stade.</p>
          </div>
          <button class="ghost" data-act="board-refresh" type="button">Actualiser</button>
        </div>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        ${chips}
        <div class="kpis">
          <article class="kpi lead">
            <span class="label">Chiffre d’affaires</span>
            <strong>${dh(totals.revenue)}<small> DH</small></strong>
            <em>${totals.sold} billet${totals.sold > 1 ? "s" : ""} confirmé${totals.sold > 1 ? "s" : ""}</em>
          </article>
          <article class="kpi">
            <span class="label">Places restantes</span>
            <strong>${dh(totals.free)}</strong>
            <em>sur ${dh(totals.capacity)} places</em>
          </article>
          <article class="kpi">
            <span class="label">Occupation</span>
            <strong>${rate}<small> %</small></strong>
            <em>${dh(totals.taken)} places prises</em>
          </article>
          <article class="kpi">
            <span class="label">Panier moyen</span>
            <strong>${dh(basket)}<small> DH</small></strong>
            <em>${totals.vip} loge${totals.vip > 1 ? "s" : ""} VIP</em>
          </article>
        </div>
        <div class="board-grid">
          <section>
            <p class="eyebrow">Par tribune</p>
            <p class="meter-key"><i class="sold"></i>Vendus<i class="held"></i>Prises sur le plan</p>
            ${categories.map((item) => `
              <div class="cat-row">
                <div>
                  <strong>${esc(item.stand.name.replace("Tribune ", ""))}</strong>
                  <em>porte ${esc(item.stand.gate)}</em>
                </div>
                ${meter(item.sold, item.taken, item.capacity)}
                <div class="cat-nums">
                  <b>${dh(item.free)} restantes</b>
                  <span>${item.sold} vendu${item.sold > 1 ? "s" : ""} · ${dh(item.revenue)} DH</span>
                </div>
              </div>
            `).join("")}
          </section>
          <aside class="sales">
            <p class="eyebrow">Dernières ventes</p>
            ${latest.length ? latest.map((row) => {
              const match = matchById(row.matchId);
              const stand = standById(row.standId);
              const label = match ? `${match.home} — ${match.away}` : row.matchId;
              const place = row.vip ? "Loge VIP" : `${stand ? stand.name : row.standId} · Secteur ${row.sector} · ${row.block}${row.row}`;
              return `
                <article>
                  <div>
                    <strong>${esc(row.code)}</strong>
                    <em>${esc(label)}</em>
                    <span>${esc(place)}</span>
                  </div>
                  <b>${dh(ticketPrice(row))} DH</b>
                </article>
              `;
            }).join("") : `<p class="empty-sales">Aucun billet confirmé pour cette sélection.</p>`}
          </aside>
        </div>
        <section class="match-boards">
          <p class="eyebrow">Match par match</p>
          ${matchRows.map((item) => `
            <article class="match-board">
              <header>
                <div>
                  <span class="tag">${esc(item.match.tag)}</span>
                  <strong>${esc(item.match.home)} — ${esc(item.match.away)}</strong>
                  <em>${esc(item.match.when)} · ${esc(item.match.place)}</em>
                </div>
                <div class="match-ca">
                  <b>${dh(item.revenue)} DH</b>
                  <span>${item.sold} vendu${item.sold > 1 ? "s" : ""} · ${dh(item.free)} restantes</span>
                </div>
              </header>
              ${item.stands.map((stand) => `
                <div class="cat-row slim">
                  <div>
                    <strong>${esc(stand.stand.name.replace("Tribune ", ""))}</strong>
                    <em>${priceFor(item.match.sport, stand.stand.id)} DH</em>
                  </div>
                  ${meter(stand.sold, stand.taken, stand.capacity)}
                  <div class="cat-nums">
                    <b>${dh(stand.free)} restantes</b>
                    <span>${stand.sold} vendu${stand.sold > 1 ? "s" : ""} · ${dh(stand.revenue)} DH</span>
                    <span class="blocks-left">${stand.sectors} secteurs · 384 sièges</span>
                  </div>
                </div>
              `).join("")}
            </article>
          `).join("")}
        </section>
      </div>
    </section>
  `;
}

/* Recharge matchs et billets avant d'afficher les chiffres. */
async function openBoard() {
  state.ledger = null;
  state.notice = "";
  if (state.screen === "board") render();
  try {
    await loadMatches();
    state.ledger = await api("/api/reservations");
    state.notice = "";
  } catch (error) {
    state.ledger = [];
    state.notice = error.message;
  }
  if (state.screen === "board") render();
}

/* Précharge les photos des tribunes pour que la descente soit nette. */
function preloadStandPhotos() {
  STANDS.forEach((stand) => {
    const img = new Image();
    img.src = photoFor(stand);
  });
}

/* Plan du lieu. Pendant la descente, la photo de la tribune se superpose. */
function renderStadium() {
  const match = matchById(state.match);
  const flying = state.screen === "flying";
  const stand = flying ? standById(state.stand) : null;
  preloadStandPhotos();
  return `
    <section class="screen map-screen">
      ${topbar(`<b>${esc(match.home)} — ${esc(match.away)}</b> · ${esc(match.when)}`, true)}
      ${stadiumPhoto(true)}
      ${flying ? `<div class="dive"><img src="${photoFor(stand)}" alt="${esc(stand.name)}" draggable="false" /></div>` : ""}
      ${flying ? `<div class="fly-caption"><span>Descente</span><strong>${esc(stand.name)}</strong></div>` : `<div class="hint">${dh(stadiumCapacity(match))} places · un secteur à la fois</div>`}
      <div class="tip" id="tip" hidden></div>
    </section>
  `;
}

/* Colonnes du plan : assez de cases pour rester cliquables sur la photo. */
function sectorColumns(count) {
  if (count <= 4) return count;
  if (count <= 8) return 4;
  if (count <= 16) return 8;
  if (count <= 32) return count > 26 ? 16 : 13;
  return 15;
}

/* Liste des secteurs, posée sur la photo de la tribune du sport choisi. */
function renderSectors() {
  const stand = standById(state.stand);
  const match = matchById(state.match);
  const count = sectorTotal(stand.id, match);
  const sport = state.sport || "football";
  const cells = [];
  for (let i = 1; i <= count; i++) {
    const code = sectorCode(i);
    const free = sectorFree(stand.id, code);
    cells.push(`
      <button class="sector-zone ${free === 0 ? "full" : ""}" data-act="sector" data-id="${code}" data-free="${free}" type="button" aria-label="Secteur ${code}, ${dh(free)} places ${free === SEATS_PER_SECTOR ? "libres" : "restantes"}">
        <span>${code}</span>
        <em>${dh(free)}</em>
      </button>
    `);
  }
  return `
    <section class="screen sectors-screen">
      ${topbar(`<b>${esc(stand.name)}</b> · ${esc(match.home)} — ${esc(match.away)}`, true)}
      <div class="stand-map">
        <div class="stand-map-copy">
          <p class="eyebrow">${esc(venueOf(match).name)} · ${dh(stadiumCapacity(match))} places</p>
          <h1>Choisissez un secteur.</h1>
          <p class="lede">${esc(stand.name)} · ${count} secteurs sur la photo. Chaque secteur ouvre 384 sièges.</p>
        </div>
        <div class="stand-stage sport-${esc(sport)} zone-${esc(stand.id)}">
          <img src="${photoFor(stand)}" alt="${esc(stand.name)}" draggable="false" />
          <div class="sector-layer count-${count}" style="--sector-cols:${sectorColumns(count)}">${cells.join("")}</div>
        </div>
      </div>
      <div class="tip" id="tip" hidden></div>
    </section>
  `;
}

/* Plan des 384 sièges du secteur. Le billet s'ouvre quand un siège libre est choisi. */
function renderSeats() {
  const stand = standById(state.stand);
  const match = matchById(state.match);
  const notice = state.notice ? `<p class="notice seat-notice">${esc(state.notice)}</p>` : "";
  const bands = BLOCKS.map((block) => {
    const rows = [];
    for (let r = 1; r <= ROWS; r++) {
      const seats = [];
      for (let c = 1; c <= COLS; c++) {
        const taken = isTaken(stand.id, block.id, r, c);
        const mine = state.seat && state.seat.block === block.id && state.seat.row === r && state.seat.col === c;
        seats.push(`<button class="seat ${taken ? "taken" : ""} ${mine ? "mine" : ""}" style="background:${block.tint}" data-act="seat" data-block="${block.id}" data-block-name="${esc(block.name)}" data-row="${r}" data-col="${c}" data-taken="${taken ? "1" : "0"}" aria-label="${esc(block.name)} rang ${r} siège ${c}"></button>`);
      }
      rows.push(`<div class="row"><span class="row-no">${r}</span>${seats.join("")}</div>`);
    }
    return `<div class="band" data-block-hover="${block.id}" data-block-name="${esc(block.name)}"><div class="rows">${rows.join("")}</div><div class="band-name">${esc(block.name)}</div></div>`;
  }).join("");

  return `
    <section class="screen seats-screen">
      ${topbar(`<b>${esc(stand.name)} · Secteur ${esc(state.sector)}</b> · ${esc(match.home)} — ${esc(match.away)}`, true)}
      ${notice}
      <div class="bowl-view">
        <div class="mosaic-wrap">
          <div class="mosaic">${bands}</div>
          <div class="toward">${esc(fieldToward())}</div>
          <div class="pitch-lip"></div>
        </div>
      </div>
      <div class="legend">
        <span><i style="background:#c6a36a"></i>Libre</span>
        <span><i class="taken-swatch"></i>Prise</span>
        <span><i style="background:#e8d3a4"></i>Votre place</span>
      </div>
      ${state.seat ? `<div class="ticket-layer"><div class="dim" data-act="clear"></div>${ticketMarkup()}</div>` : ""}
      <div class="tip" id="tip" hidden></div>
    </section>
  `;
}

/* Aperçu depuis le siège, ou depuis la loge, avant la confirmation. */
function renderView() {
  const stand = standById(state.stand);
  const match = matchById(state.match);
  const label = `${stand.name} · Secteur ${state.sector} · ${state.seat.blockName} · Rang ${state.seat.row} · Siège ${state.seat.col}`;
  return `
    <section class="screen view-screen">
      ${topbar("<b>Vue depuis ton siège</b>", true)}
      <img class="seat-photo" src="${esc(photoFor(stand))}" alt="Vue depuis ${esc(stand.name)}" />
      <div class="seat-shade"></div>
      <div class="view-card">
        <div class="tip" style="position:relative; width:auto;">
          <div class="kicker">${esc(match.home)} — ${esc(match.away)}</div>
          <div class="name">${esc(label)}</div>
          <div class="left">${esc(match.when)}</div>
          <div class="price">${priceOf()}<small>DH</small></div>
        </div>
      </div>
      <div class="dock">
        <button class="solid" data-act="confirm">Confirmer le billet</button>
        <button class="ghost" data-act="back-seat">Choisir un autre siège</button>
      </div>
    </section>
  `;
}

/* Écran final : billet, code et téléchargement PDF. */
function renderDone() {
  const match = matchById(state.match);
  return `
    <section class="done">
      <div class="done-card">
        <p class="eyebrow">Billet confirmé</p>
        <h1>Ta place est gardée.</h1>
        <p class="lede" style="margin-inline:auto;">${esc(match.home)} — ${esc(match.away)} · ${esc(match.when)}. Présente ce billet à la porte, 45 minutes avant le coup d’envoi.</p>
        <p class="lede" style="margin-inline:auto;">${state.emailSent
          ? `Un e-mail avec ce billet a été envoyé à ${esc(state.bookedEmail)}. Le téléchargement reste facultatif.`
          : `Le billet est gardé. Aucun e-mail n’a été remis à ${esc(state.bookedEmail || "votre compte")}. Téléchargez le PDF.`}</p>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        ${ticketMarkup()}
        <div class="code">CODE ${esc(state.code)}</div>
        <div class="done-actions">
          ${state.ticketId ? `<button class="solid" data-act="download-pdf" data-id="${state.ticketId}">Télécharger PDF</button>` : ""}
          <button class="ghost" data-act="again">Réserver une autre place</button>
          <button class="ghost" data-act="matches">Changer de match</button>
        </div>
      </div>
    </section>
  `;
}

/* Liste des billets du client connecté. */
function renderMyTickets() {
  const rows = state.myTickets || [];
  return `
    <section class="screen admin my-tickets">
      ${topbar("Mes billets", true)}
      <div class="admin-wrap">
        <p class="eyebrow">Espace client</p>
        <h1>Vos réservations</h1>
        ${state.notice ? `<p class="notice">${esc(state.notice)}</p>` : ""}
        <div class="admin-list">
          ${rows.length === 0 ? `<p class="lede">Aucun billet pour le moment.</p>` : rows.map((row) => {
            const match = matchById(row.matchId);
            const title = match ? `${match.home} — ${match.away}` : row.matchId;
            return `
              <article class="admin-row">
                <div>
                  <span class="tag">${esc(row.code)}</span>
                  <strong>${esc(title)}</strong>
                  <em>${esc(row.standId)} · Secteur ${esc(row.sector)} · Bloc ${esc(row.block)} · Rang ${esc(row.row)} · Siège ${esc(row.col)}${row.vip ? " · VIP" : ""} · ${row.price ?? "—"} DH</em>
                </div>
                <div>
                  <button class="solid" data-act="download-pdf" data-id="${row.id}">PDF</button>
                </div>
              </article>
            `;
          }).join("")}
        </div>
      </div>
    </section>
  `;
}

/* Affiche l'écran demandé par state.screen. Lance le zoom si on est en descente. */
function render() {
  const view = {
    auth: renderAuth,
    sport: renderSport,
    matches: renderMatches,
    stadium: renderStadium,
    flying: renderStadium,
    sectors: renderSectors,
    seats: renderSeats,
    tickets: renderMyTickets,
    view: renderView,
    done: renderDone,
  }[state.screen];
  app.innerHTML = view();
  if (state.screen === "sport") {
    sportPreviewArmed = false;
    window.setTimeout(() => {
      if (state.screen === "sport") sportPreviewArmed = true;
    }, 280);
  }
  if (state.screen === "flying") {
    const section = app.querySelector(".map-screen");
    const id = state.stand;
    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
        if (!section || state.screen !== "flying" || state.stand !== id) return;
        section.classList.add("flying", `zoom-${id}`);
      });
    });
  }
}

/* Bulle au curseur. bad=true la passe en style « place prise ». */
function showTip(html, x, y, bad) {
  const tip = document.getElementById("tip");
  if (!tip) return;
  tip.innerHTML = html;
  tip.hidden = false;
  tip.classList.toggle("bad", !!bad);
  const rect = tip.getBoundingClientRect();
  let left = x + 18;
  let top = y + 18;
  if (left + rect.width > window.innerWidth - 8) left = x - rect.width - 14;
  if (top + rect.height > window.innerHeight - 8) top = y - rect.height - 14;
  tip.style.left = `${left}px`;
  tip.style.top = `${top}px`;
}

/* Cache la bulle de survol. */
function hideTip() {
  const tip = document.getElementById("tip");
  if (tip) tip.hidden = true;
}

/* Contenu de la bulle : nom, places restantes, prix. */
function tipCard(kicker, name, left, price, bad) {
  return `
    <div class="kicker">${esc(kicker)}</div>
    <div class="name">${esc(name)}</div>
    <div class="left">${esc(left)}</div>
    ${bad ? "" : `<div class="price">${price}<small>DH</small></div>`}
  `;
}

/* Clics de toute l'application. data-act dit quelle action lancer. */
app.addEventListener("click", (event) => {
  const target = event.target.closest("[data-act]");
  if (!target || target.disabled) return;
  const act = target.dataset.act;

  if (act === "toggle-auth") {
    state.authMode = state.authMode === "login" ? "register" : "login";
    state.notice = "";
    render();
    return;
  }
  if (act === "login") {
    clientLogin();
    return;
  }
  if (act === "register") {
    clientRegister();
    return;
  }
  if (act === "logout") {
    clientLogout();
    return;
  }
  if (act === "my-tickets") {
    openMyTickets();
    return;
  }
  if (act === "download-pdf") {
    downloadTicketPdf(Number(target.dataset.id));
    return;
  }

    /* Accueil → liste des matchs de ce sport. */
    if (act === "sport" && (target.dataset.id === "football" || target.dataset.id === "basket" || target.dataset.id === "tennis" || target.dataset.id === "ufc")) {
    state.sport = target.dataset.id;
    state.screen = "matches";
    render();
  }
    /* Ouvre le plan du lieu et charge les places déjà vendues. */
    if (act === "match") {
    state.match = target.dataset.id;
    state.stand = null;
    state.sector = null;
    state.seat = null;
    state.vip = false;
    state.notice = "";
    state.screen = "stadium";
    loadReservations(state.match).then(() => {
      if (state.screen === "stadium" && state.match === target.dataset.id) render();
    }).catch(() => render());
    render();
  }
    /* Descente vers la tribune, puis écran des secteurs. */
    if (act === "stand") {
    if (state.screen !== "stadium") return;
    state.stand = target.dataset.id;
    state.sector = null;
    state.seat = null;
    state.vip = false;
    state.screen = "flying";
    render();
    clearTimeout(flyTimer);
    flyTimer = setTimeout(() => {
      const matchId = state.match;
      loadReservations(matchId).catch(() => {}).finally(() => {
        if (state.screen !== "flying" || state.match !== matchId) return;
        state.screen = "sectors";
        render();
      });
    }, 1650);
  }
    /* Ouvre les 384 sièges de ce secteur. */
    if (act === "sector") {
    state.sector = target.dataset.id;
    state.seat = null;
    state.vip = false;
    state.screen = "seats";
    render();
  }
    /* Sélectionne un siège libre et ouvre le billet. */
    if (act === "seat") {
    if (target.dataset.taken === "1") return;
    state.seat = {
      block: target.dataset.block,
      blockName: target.dataset.blockName,
      row: target.dataset.row,
      col: target.dataset.col,
    };
    state.vip = false;
    if (state.passUrl) URL.revokeObjectURL(state.passUrl);
    state.passUrl = "";
    render();
    loadSeatPass();
  }
    /* Ferme le billet sans garder le siège. */
    if (act === "clear") {
    state.seat = null;
    state.vip = false;
    render();
  }
    /* Bascule entre le siège choisi et la loge VIP. */
    if (act === "vip") {
    state.vip = !state.vip;
    render();
  }
    /* Passe à l'aperçu de la vue avant de confirmer. */
    if (act === "keep") {
    state.screen = "view";
    render();
  }
    /* Confirme le billet et l'écrit en base. */
    if (act === "confirm") {
    confirmSeat();
  }
    /* Recule d'un écran dans le parcours. */
    if (act === "back") {
    clearTimeout(flyTimer);
    const order = { matches: "sport", stadium: "matches", flying: "stadium", sectors: "stadium", seats: "sectors", view: "seats", done: "stadium", tickets: "sport" };
    if (state.screen === "seats") state.seat = null;
    if (state.screen === "sectors") state.sector = null;
    state.screen = order[state.screen] || "sport";
    if (state.screen === "stadium") hideTip();
    render();
  }
    /* Revient au plan des sièges depuis la vue. */
    if (act === "back-seat") {
    state.screen = "seats";
    state.seat = null;
    state.vip = false;
    render();
  }
    /* Recommence une réservation sur le même match. */
    if (act === "again") {
    state.seat = null;
    state.sector = null;
    state.vip = false;
    state.screen = "stadium";
    render();
  }
    /* Retourne à la liste des matchs. */
    if (act === "matches") {
    state.seat = null;
    state.vip = false;
    state.stand = null;
    state.screen = "matches";
    render();
  }
});

/* Évite qu'un clic d'inscription laisse le curseur sur une carte et change la photo tout seul. */
let sportPreviewArmed = false;

/* Survol : change la photo du sport, allume une tribune, ou décrit un siège. */
app.addEventListener("pointerover", (event) => {
  const card = event.target.closest(".sport-card");
  if (card && state.screen === "sport" && card.dataset.id) {
    if (sportPreviewArmed) previewVenue(card.dataset.id);
    return;
  }
  const stand = event.target.closest(".stand");
  if (stand && state.screen === "stadium") {
    document.querySelectorAll(".stand").forEach((node) => node.classList.toggle("is-hot", node.dataset.id === stand.dataset.id));
    const info = standById(stand.dataset.id);
    const left = seatsLeft(info.id);
    showTip(tipCard("Tribune", info.name, `${left} places restantes`, priceFor(activeSport(), info.id)), event.clientX, event.clientY);
    return;
  }
  const sector = event.target.closest(".sector-zone");
  if (sector && state.screen === "sectors") {
    const free = Number(sector.dataset.free || 0);
    const standInfo = standById(state.stand);
    showTip(
      tipCard(standInfo.name, `Secteur ${sector.dataset.id}`, `${dh(free)} places ${free === SEATS_PER_SECTOR ? "libres" : "restantes"}`, priceFor(activeSport(), standInfo.id), free === 0),
      event.clientX,
      event.clientY
    );
    return;
  }
  const seat = event.target.closest(".seat");
  if (seat && state.screen === "seats") {
    const standInfo = standById(state.stand);
    if (seat.dataset.taken === "1") {
      showTip(tipCard(seat.dataset.blockName, "Prise", `Rang ${seat.dataset.row} · Siège ${seat.dataset.col}`, "", true), event.clientX, event.clientY, true);
    } else {
      const left = seatsLeft(state.stand, seat.dataset.block);
      showTip(
        tipCard(seat.dataset.blockName, `Rang ${seat.dataset.row} · Siège ${seat.dataset.col}`, `${left} places dans ce bloc`, priceFor(activeSport(), standInfo.id)),
        event.clientX,
        event.clientY
      );
    }
  }
});

/* Fait suivre la bulle du curseur, sans la laisser sortir de l'écran. */
app.addEventListener("pointermove", (event) => {
  if (state.screen === "sport") sportPreviewArmed = true;
  const tip = document.getElementById("tip");
  if (!tip || tip.hidden) return;
  if (!event.target.closest(".stand, .seat, .sector-zone")) return;
  const rect = tip.getBoundingClientRect();
  let left = event.clientX + 18;
  let top = event.clientY + 18;
  if (left + rect.width > window.innerWidth - 8) left = event.clientX - rect.width - 14;
  if (top + rect.height > window.innerHeight - 8) top = event.clientY - rect.height - 14;
  tip.style.left = `${left}px`;
  tip.style.top = `${top}px`;
});

/* Quitte le survol : revient au football, ou éteint la tribune et la bulle. */
app.addEventListener("pointerout", (event) => {
  const card = event.target.closest(".sport-card");
  if (card && state.screen === "sport") {
    const next = event.relatedTarget && event.relatedTarget.closest && event.relatedTarget.closest(".sport-card");
    if (!next) previewVenue("default");
  }
  if (event.target.closest(".stand")) {
    const to = event.relatedTarget && event.relatedTarget.closest && event.relatedTarget.closest(".stand");
    if (!to) {
      document.querySelectorAll(".stand").forEach((node) => node.classList.remove("is-hot"));
      hideTip();
    }
  }
  if (event.target.closest(".seat") && !(event.relatedTarget && event.relatedTarget.closest && event.relatedTarget.closest(".seat"))) {
    hideTip();
  }
  if (event.target.closest(".sector-zone") && !(event.relatedTarget && event.relatedTarget.closest && event.relatedTarget.closest(".sector-zone"))) {
    hideTip();
  }
});

/* Connexion client. */
async function clientLogin() {
  const email = document.getElementById("a-email")?.value.trim() || "";
  const password = document.getElementById("a-password")?.value || "";
  try {
    const data = await api("/api/auth/login", { method: "POST", body: JSON.stringify({ email, password }) });
    setSession(data.token, data.user);
    state.notice = "";
    state.screen = "sport";
    await Promise.all([loadMatches(), loadPrices()]);
    render();
  } catch (error) {
    state.notice = error.message;
    render();
  }
}

/* Inscription client. */
async function clientRegister() {
  const name = document.getElementById("a-name")?.value.trim() || "";
  const email = document.getElementById("a-email")?.value.trim() || "";
  const password = document.getElementById("a-password")?.value || "";
  try {
    const data = await api("/api/auth/register", {
      method: "POST",
      body: JSON.stringify({ name, email, password }),
    });
    setSession(data.token, data.user);
    state.notice = "";
    state.screen = "sport";
    await Promise.all([loadMatches(), loadPrices()]);
    render();
  } catch (error) {
    state.notice = error.message;
    render();
  }
}

/* Déconnexion client. */
async function clientLogout() {
  try {
    if (state.token) await api("/api/auth/logout", { method: "POST", body: "{}" });
  } catch (error) {
    /* On efface quand même la session locale. */
  }
  setSession("", null);
  state.screen = "auth";
  state.authMode = "login";
  state.notice = "";
  render();
}

/* Charge et affiche les billets du client. */
async function openMyTickets() {
  state.screen = "tickets";
  state.notice = "";
  render();
  try {
    state.myTickets = await api("/api/my/reservations");
  } catch (error) {
    state.notice = error.message;
    state.myTickets = [];
  }
  render();
}

/* Télécharge le PDF du billet avec le jeton client. */
async function downloadTicketPdf(id) {
  if (!id) return;
  try {
    const res = await fetch(`/api/tickets/${id}/pdf`, {
      headers: { Authorization: `Bearer ${state.token}` },
    });
    if (!res.ok) {
      const data = await res.json().catch(() => ({}));
      throw new Error(data.error || "Téléchargement impossible.");
    }
    const blob = await res.blob();
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `GRADIN-${id}.pdf`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  } catch (error) {
    state.notice = error.message;
    render();
  }
}

/* Enregistre le billet. En cas de place déjà prise, revient au plan des sièges. */
async function confirmSeat() {
  const stand = standById(state.stand);
  const key = seatKey(stand.id, state.sector, state.seat.block, state.seat.row, state.seat.col);
  try {
    const saved = await api(`/api/matches/${encodeURIComponent(state.match)}/reservations`, {
      method: "POST",
      body: JSON.stringify({
        standId: stand.id,
        sector: state.sector,
        block: state.seat.block,
        row: String(state.seat.row),
        col: String(state.seat.col),
        vip: false,
      }),
    });
    if (!state.booked.includes(key)) state.booked.push(key);
    state.code = saved.code;
    state.ticketId = saved.id;
    state.emailSent = saved.emailSent === true;
    state.bookedEmail = saved.email || state.user?.email || "";
    state.notice = "";
    state.screen = "done";
    render();
    loadBookedPass(saved.id);
  } catch (error) {
    state.notice = error.message;
    try {
      await loadReservations(state.match);
    } catch (loadError) {
      state.notice = loadError.message;
    }
    state.seat = null;
    state.vip = false;
    state.screen = "seats";
    render();
  }
}

/* Restaure la session ou affiche l'écran de connexion. */
async function boot() {
  if (!state.token) {
    state.screen = "auth";
    render();
    return;
  }
  try {
    const data = await api("/api/auth/me");
    state.user = data.user;
    state.screen = "sport";
    await Promise.all([loadMatches(), loadPrices()]);
    render();
  } catch (error) {
    setSession("", null);
    state.screen = "auth";
    state.notice = "";
    render();
  }
}

boot();
