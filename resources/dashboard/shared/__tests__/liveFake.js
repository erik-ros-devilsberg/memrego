import { startLive } from '../live.js';

// Start live updates (live.js) on a stand-in for Echo, so a test can push a
// change or a reconnect by hand. Call stopLive() after the test.
export function startFakeLive() {
    const live = { push: null, connection: null };
    startLive(1, {
        createEcho: () => ({
            private: () => ({ listen: (event, handler) => { live.push = handler; } }),
            connector: { onConnectionChange: (handler) => { live.connection = handler; } },
            socketId: () => null,
            leaveAllChannels: () => {},
            disconnect: () => {},
        }),
    });
    return live;
}
