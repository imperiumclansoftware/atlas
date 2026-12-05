// Documentation Atlas : boutons « Copier » et réglage des exemples (adresse, jeu, style, clé).
// Servie sous la CSP de la console (Trusted Types) : aucune écriture de HTML, uniquement textContent et createElement.
{
  const EXEMPLE = { base: 'https://cartes.exemple.fr', jeu: 'france', style: 'bright', cle: 'atl_VOTRE_CLE' };
  const blocs = [];
  const champs = {
    base: document.getElementById('base'),
    jeu: document.getElementById('jeu'),
    style: document.getElementById('style'),
    cle: document.getElementById('cle'),
  };
  const etat = document.getElementById('etat');
  const jeux = document.getElementById('jeux');
  const schema = document.getElementById('svg-style');
  let serveurAtlas = false;

  // Blocs de code : étiquette de langage et bouton Copier.
  for (const pre of document.querySelectorAll('pre[data-lang]')) {
    const code = pre.querySelector('code') ?? pre;
    const cadre = document.createElement('div');
    cadre.className = 'code';
    pre.replaceWith(cadre);
    const etiquette = document.createElement('span');
    etiquette.className = 'lang';
    etiquette.textContent = pre.dataset.lang;
    const bouton = document.createElement('button');
    bouton.type = 'button';
    bouton.className = 'copy';
    bouton.textContent = 'Copier';
    bouton.setAttribute('aria-label', 'Copier le code ' + pre.dataset.lang);
    bouton.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(code.textContent);
        bouton.textContent = 'Copié';
      } catch {
        bouton.textContent = 'Copie refusée';
      }
      setTimeout(() => { bouton.textContent = 'Copier'; }, 1600);
    });
    cadre.append(etiquette, pre, bouton);
    blocs.push({ code, texte: code.textContent });
  }

  const valeurs = () => {
    const base = champs.base.value.trim().replace(/\/+$/, '');
    const jeu = champs.jeu.value.trim();
    const cle = champs.cle.value.trim();
    return {
      base: /^https?:\/\/[^\s"'<>]+$/.test(base) ? base : EXEMPLE.base,
      jeu: /^[a-z0-9][a-z0-9-]{0,62}$/.test(jeu) ? jeu : EXEMPLE.jeu,
      style: champs.style.value,
      cle: /^[A-Za-z0-9_-]{16,128}$/.test(cle) ? cle : EXEMPLE.cle,
    };
  };

  const appliquer = () => {
    const v = valeurs();
    for (const { code, texte } of blocs) {
      code.textContent = texte
        .replaceAll(EXEMPLE.base, v.base)
        .replace(/\bfrance\b/g, v.jeu)
        .replace(/\bbright\b/g, v.style)
        .replaceAll(EXEMPLE.cle, v.cle);
    }
    if (schema) schema.textContent = `/styles/${v.style}/${v.jeu}.json`;
  };

  // Sur un serveur Atlas, la page lit le catalogue réel : adresse publique et jeux accessibles.
  const charger = async () => {
    const cle = champs.cle.value.trim();
    const entetes = /^[A-Za-z0-9_-]{16,128}$/.test(cle) ? { 'X-Api-Key': cle } : {};
    try {
      const reponse = await fetch(new URL('../tiles/index.json', location.href), { headers: entetes, credentials: 'omit' });
      if (reponse.status === 403 && entetes['X-Api-Key']) {
        etat.textContent = 'Clé refusée par le serveur (invalide, révoquée ou limitée à d’autres origines).';
        return;
      }
      const donnees = await reponse.json();
      if (!reponse.ok || !Array.isArray(donnees.tilesets)) throw new Error('catalogue');
      serveurAtlas = true;
      jeux.replaceChildren(...donnees.tilesets.map((t) => new Option(String(t.name), String(t.id))));
      const premier = donnees.tilesets[0];
      if (premier) {
        const url = String(premier.tilejson);
        const i = url.indexOf('/tiles/');
        if (i > 0) champs.base.value = url.slice(0, i);
        if (!donnees.tilesets.some((t) => t.id === champs.jeu.value)) champs.jeu.value = String(premier.id);
        etat.textContent = `${donnees.tilesets.length} jeu(x) accessible(s) sur ce serveur : les exemples utilisent ses vraies adresses.`;
      } else {
        champs.base.value = new URL('..', location.href).href.replace(/\/$/, '');
        etat.textContent = 'Aucun jeu public sur ce serveur : saisissez une clé pour voir les jeux protégés.';
      }
      appliquer();
    } catch {
      etat.textContent = serveurAtlas
        ? 'Catalogue indisponible pour le moment.'
        : 'Exemples avec des valeurs fictives : saisissez l’adresse de votre serveur.';
    }
  };

  for (const champ of Object.values(champs)) champ.addEventListener('input', appliquer);
  champs.cle.addEventListener('change', () => { if (serveurAtlas) charger(); });
  document.getElementById('reglages').addEventListener('submit', (e) => e.preventDefault());

  // Lien depuis la fiche d'un jeu dans la console : documentation/?jeu=<identifiant>
  const demande = new URLSearchParams(location.search).get('jeu');
  if (demande && /^[a-z0-9][a-z0-9-]{0,62}$/.test(demande)) champs.jeu.value = demande;

  appliquer();
  charger();
}
