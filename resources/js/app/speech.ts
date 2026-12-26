import { useEffect, useRef, useState } from 'react';
import { keep, kept } from './keep';

export const languages = [
    ['en-IN', 'English'],
    ['hi-IN', 'Hindi'],
    ['te-IN', 'Telugu'],
    ['ta-IN', 'Tamil'],
    ['kn-IN', 'Kannada'],
    ['ml-IN', 'Malayalam'],
    ['mr-IN', 'Marathi'],
    ['gu-IN', 'Gujarati'],
    ['bn-IN', 'Bengali'],
    ['pa-IN', 'Punjabi'],
] as const;

interface Heard {
    results: ArrayLike<ArrayLike<{ transcript: string }>>;
}
interface Listener {
    lang: string;
    interimResults: boolean;
    onresult: ((event: Heard) => void) | null;
    onerror: ((event: { error: string }) => void) | null;
    onend: (() => void) | null;
    start: () => void;
    abort: () => void;
    stop: () => void;
}
type Maker = new () => Listener;

/** Not a part of every browser. Without it, the microphone on the keyboard of the phone does the same. */
function maker(): Maker | undefined {
    const place = window as unknown as { SpeechRecognition?: Maker; webkitSpeechRecognition?: Maker };
    return place.SpeechRecognition ?? place.webkitSpeechRecognition;
}

const problems: Record<string, string> = {
    'not-allowed': 'The microphone is switched off for this site. Allow it in your browser, or use the microphone on your keyboard.',
    'service-not-allowed': 'Speaking does not work here. Use the microphone on your keyboard.',
    'no-speech': 'I heard nothing. Press Speak and try again.',
    network: 'Speaking needs the internet. Try again when you are online.',
};

/** Turns speech into words in the text box. It never sends them: the person checks first. */
export function useSpeech(onWords: (words: string) => void) {
    const [listening, setListening] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [language, setLanguage] = useState(() => kept('speech-language') ?? 'en-IN');
    const active = useRef<Listener | null>(null);

    useEffect(() => () => active.current?.abort(), []);

    function start(inLanguage = language) {
        const Make = maker();
        setProblem(null);
        active.current?.abort();
        if (!Make) {
            setProblem('This browser cannot listen. Use the microphone on your keyboard: it types what you say.');
            return;
        }
        const listener = new Make();
        listener.lang = inLanguage;
        listener.interimResults = true;
        listener.onresult = (event) =>
            onWords(
                Array.from(event.results)
                    .map((result) => result[0]?.transcript ?? '')
                    .join(' ')
                    .trim(),
            );
        listener.onerror = (event) => {
            if (event.error !== 'aborted') setProblem(problems[event.error] ?? 'That did not work. Try again, or type it.');
        };
        listener.onend = () => {
            if (active.current !== listener) return;
            active.current = null;
            setListening(false);
        };
        active.current = listener;
        setListening(true);
        try {
            listener.start();
        } catch {
            active.current = null;
            setListening(false);
            setProblem('That did not work. Try again, or type it.');
        }
    }

    return {
        listening,
        problem,
        language,
        start: () => start(),
        stop: () => active.current?.stop(),
        choose: (next: string) => {
            keep('speech-language', next);
            setLanguage(next);
            if (listening) start(next);
        },
    };
}
