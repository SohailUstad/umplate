#!/usr/bin/env python3
"""Reproduce five sample-free, original instrumental loops for the reel music library.

Only mathematical oscillators and seeded synthetic percussion are used. No audio
recording, sample pack, existing song, or third-party melody is included.
"""
from array import array
from pathlib import Path
import json
import math
import random
import struct
import wave

ROOT = Path(__file__).resolve().parents[1]
RATE = 22050
TAU = 2 * math.pi
TRACKS = [
    ('Warm Arrival', 72, 60, 'piano', [[0,4,7,11], [9,12,16,19], [5,9,12,16], [7,11,14,16]], 4101),
    ('Golden Light', 76, 62, 'pluck', [[0,4,7,9], [5,9,12,16], [2,5,9,12], [7,11,14,19]], 4102),
    ('Quiet Orbit', 64, 57, 'bell', [[0,3,7,10], [5,8,12,15], [8,12,15,19], [7,10,14,17]], 4103),
    ('Soft Bloom', 80, 65, 'piano', [[0,4,7,11], [2,5,9,12], [5,9,12,14], [7,11,14,16]], 4104),
    ('Evening Welcome', 60, 59, 'warm', [[0,4,7,11], [9,12,16,19], [5,9,12,16], [2,7,11,14]], 4105),
]

def hz(midi):
    return 440 * 2 ** ((midi - 69) / 12)

def add_tone(buf, start, duration, midi, gain, instrument, seed_phase=0):
    """Add a finite oscillator voice circularly, so release tails cross loop ends."""
    frequency = hz(midi)
    first = round(start * RATE)
    count = round(duration * RATE)
    length = len(buf)
    attack = .028 if instrument in ('piano', 'pluck', 'bell') else .30
    release = min(.65, duration * .3)
    for i in range(count):
        t = i / RATE
        fade_in = min(1.0, t / attack)
        fade_out = min(1.0, max(0.0, (duration - t) / release))
        if instrument == 'piano':
            env = math.exp(-t * 2.5) * fade_in * fade_out
            value = math.sin(TAU * frequency * t + seed_phase)
            value += .24 * math.exp(-t * 1.8) * math.sin(TAU * frequency * 2 * t)
            value += .075 * math.exp(-t * 3) * math.sin(TAU * frequency * 3 * t)
        elif instrument == 'pluck':
            env = math.exp(-t * 3.2) * fade_in * fade_out
            value = math.sin(TAU * frequency * t)
            value += .20 * math.sin(TAU * frequency * 2 * t)
            value += .055 * math.sin(TAU * frequency * 4 * t)
        elif instrument == 'bell':
            env = math.exp(-t * 1.6) * fade_in * fade_out
            value = math.sin(TAU * frequency * t)
            value += .14 * math.exp(-t * 2) * math.sin(TAU * frequency * 3 * t)
            value += .025 * math.exp(-t * 3) * math.sin(TAU * frequency * 5 * t)
        else:
            env = fade_in * fade_out * (.82 + .18 * math.sin(math.pi * t / duration))
            value = .78 * math.sin(TAU * frequency * t)
            value += .12 * math.sin(TAU * frequency * 2 * t)
        buf[(first + i) % length] += gain * env * value

def add_soft_tap(buf, start, rng, gain):
    first = round(start * RATE)
    length = len(buf)
    # Short wooden/shaker-like synthesized texture; no samples are used.
    previous = 0.0
    for i in range(round(.055 * RATE)):
        t = i / RATE
        noise = rng.uniform(-1, 1)
        previous = .70 * previous + .30 * noise
        env = math.sin(math.pi * min(1, t / .055)) * math.exp(-t * 65)
        buf[(first + i) % length] += gain * previous * env

def make_track(index, spec):
    name, tempo, key, instrument, chords, seed = spec
    beat = 60 / tempo
    duration = 16 * beat
    buf = array('d', [0.0]) * round(duration * RATE)
    rng = random.Random(seed)
    for bar, chord in enumerate(chords):
        when = 4 * bar * beat
        # An understated sustained harmony and rounded bass under each bar.
        for degree in chord:
            add_tone(buf, when, 4.4 * beat, key + degree, .032, 'warm')
        add_tone(buf, when, 3.8 * beat, key + chord[0] - 24, .105, 'warm')
        # Original seed-generated arpeggio contour, with one intentional breath.
        pattern = [0, 2, 1, 3, 2, 0, 3, 1]
        offset = rng.randrange(4)
        for step in range(8):
            if step == (bar + index) % 8:
                continue
            degree = chord[pattern[(step + offset) % 8]]
            octave = 12 if (step + bar + index) % 5 == 0 else 0
            gain = .125 * (.85 + rng.random() * .25)
            add_tone(buf, when + step * beat / 2, 1.4 * beat,
                     key + degree + octave, gain, instrument)
        if instrument != 'bell':
            for step in (1, 3, 5, 7):
                add_soft_tap(buf, when + step * beat / 2, rng, .035)
    # A tiny synthetic reflection adds depth and is also circular/loop-safe.
    dry = array('d', buf)
    for delay, gain in ((.113, .16), (.239, .075)):
        shift = round(delay * RATE)
        for i, value in enumerate(dry):
            buf[(i + shift) % len(buf)] += value * gain
    mean = sum(buf) / len(buf)
    centered = [value - mean for value in buf]
    rms = math.sqrt(sum(value * value for value in centered) / len(centered))
    peak = max(abs(value) for value in centered)
    scale = min(.11 / rms, .54 / peak)
    # Loop seam remains a normal waveform sample-to-sample change; all event
    # envelopes and echoes wrap circularly rather than truncating at the seam.
    pcm = [round(max(-.98, min(.98, value * scale)) * 32767) for value in centered]
    path = ROOT / 'public/assets' / f'music-{index:02d}.wav'
    with wave.open(str(path), 'wb') as output:
        output.setnchannels(1)
        output.setsampwidth(2)
        output.setframerate(RATE)
        output.writeframes(struct.pack('<' + 'h' * len(pcm), *pcm))
    largest = max(abs(value) for value in pcm)
    seam = abs(pcm[-1] - pcm[0])
    assert largest < 32767 and path.stat().st_size < 800_000
    assert 12 <= len(pcm) / RATE <= 20
    assert seam < 3000, (name, 'audible seam risk', seam)
    print(f'{name}: {len(pcm)/RATE:.3f}s, {path.stat().st_size} bytes, '
          f'peak={largest/32767:.3f}, rms={rms*scale:.3f}, seam={seam}/32767')
    return {
        'id': f'music_starter_{index:02d}',
        'name': name,
        'url': f'/assets/music-{index:02d}.wav',
        'duration': round(len(pcm) / RATE, 3),
        'builtin': True,
        'active': True,
        'licensed': True,
        'license': 'CC0-1.0',
        'origin': 'original-procedural-composition',
    }

if __name__ == '__main__':
    records = [make_track(index, spec) for index, spec in enumerate(TRACKS, 1)]
    (ROOT / 'app/starter-music.json').write_text(json.dumps(records, indent=2) + '\n')
