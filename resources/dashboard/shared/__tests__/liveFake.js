import { startLive } from '../live.js';

// Start live updates (live.js) on a stand-in for Echo, so a test can push a
// change (`push`), a chat change (`chat`) or a reconnect by hand. Call
// stopLive() after the test.
export function startFakeLive() {
    const live = { push: null, chat: null, connection: null };
    startLive(1, {
        createEcho: () => ({
            private: () => {
                const channel = {
                    listen: (event, handler) => {
                        if (event === '.chat.changed') live.chat = handler;
                        else live.push = handler;
                        return channel;
                    },
                };
                return channel;
            },
            connector: { onConnectionChange: (handler) => { live.connection = handler; } },
            socketId: () => null,
            leaveAllChannels: () => {},
            disconnect: () => {},
        }),
    });
    return live;
}
