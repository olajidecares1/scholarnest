/*
 * A pupil's Affective Domain and Psychomotor Skill ratings, 5 to 1, on the
 * class teacher's Report Cards page. Each tap saves that one item at once;
 * tapping the chosen number again clears it. "Rate all" fills every item
 * still empty with one number, for a teacher who starts from a baseline.
 *
 * See App\Http\Controllers\Staff\ResultController::updateRatings.
 */

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

export default function studentRatingsBox({ url, initial = {}, total = 16 }) {
    return {
        url,
        total,
        ratings: { ...(initial ?? {}) },
        open: false,
        state: 'idle', // idle | saving | saved | error
        needsRepush: false,
        sequence: 0,

        get rated() {
            return Object.values(this.ratings).filter((value) => value !== null && value !== undefined).length;
        },

        isChosen(key, value) {
            return this.ratings[key] === value;
        },

        // Tap a number; tap the chosen one again to clear it.
        rate(key, value) {
            const next = this.ratings[key] === value ? null : value;
            this.ratings = { ...this.ratings, [key]: next };
            this.send({ [key]: next });
        },

        // Every item still empty gets this number; rated ones are kept.
        rateAll(keys, value) {
            const changes = {};

            keys.forEach((key) => {
                if (this.ratings[key] === null || this.ratings[key] === undefined) {
                    changes[key] = value;
                }
            });

            if (Object.keys(changes).length === 0) {
                return;
            }

            this.ratings = { ...this.ratings, ...changes };
            this.send(changes);
        },

        clearAll(keys) {
            const changes = {};
            keys.forEach((key) => { changes[key] = null; });
            this.ratings = { ...this.ratings, ...changes };
            this.send(changes);
        },

        async send(changes) {
            const mine = ++this.sequence;
            this.state = 'saving';

            try {
                const response = await fetch(this.url, {
                    method: 'PUT',
                    headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ ratings: changes }),
                });

                if (!response.ok) {
                    throw new Error('save failed');
                }

                const body = await response.json();

                // Kept on this device while offline (see resources/js/offline):
                // it goes to the school by itself later.
                if (response.headers.get('X-Offline-Queued') === '1') {
                    if (mine === this.sequence) {
                        this.state = 'saved';
                    }

                    return;
                }

                if (mine !== this.sequence) {
                    return;
                }

                this.needsRepush = Boolean(body.needs_repush);
                this.state = 'saved';
            } catch (e) {
                if (mine === this.sequence) {
                    this.state = 'error';
                }

                // Retry what was sent, once the connection is back.
                setTimeout(() => {
                    if (this.state === 'error') {
                        this.send(changes);
                    }
                }, 8000);
            }
        },
    };
}
