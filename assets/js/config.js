// ID záložky: projekt podle něj pozná změnu, kterou si stránka překreslila sama (push s origin), a nepošle ji zpátky
export const CLIENT_ID = Math.random().toString(36).slice(2, 12) + Date.now().toString(36);

export const config = {
	/** Hlavička s CLIENT_ID na každém požadavku knihovny */
	clientIdHeader: 'X-Kanbadt-Client',
	/** Obnova boardu a přehledu každých N ms (záloha bez pushe projektu); 0 = vypnuto */
	pollInterval: 0,
};

const configureListeners = [];

export function onConfigure(listener) {
	configureListeners.push(listener);
}

export function configure(options = {}) {
	Object.assign(config, options);
	configureListeners.forEach((listener) => listener(config));
}
