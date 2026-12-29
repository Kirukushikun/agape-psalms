// Decoding the stems the splitter makes (Ogg Opus). The browser's own decoder is tried first; where it can't read
// Ogg Opus (some Safari versions), the packets are pulled out of the file and decoded with WebCodecs instead.

export async function decodeStem(ctx, bytes) {
  try {
    return await ctx.decodeAudioData(bytes.slice(0));
  } catch (e) {
    if (typeof AudioDecoder !== 'undefined') {
      try { return await decodeWithWebCodecs(ctx, new Uint8Array(bytes)); } catch { /* fall through to the built-in decoder */ }
    }
    return decodeWithWasm(ctx, new Uint8Array(bytes));
  }
}

// Last resort for older iPhones and other browsers with no Opus at all: a small decoder (WebAssembly) that ships with the app.
let wasm = null;
async function decodeWithWasm(ctx, u8) {
  if (typeof WebAssembly === 'undefined') throw new Error("This browser can't play the tracks (no Opus support).");
  if (!wasm) {
    const { OggOpusDecoder } = await import('ogg-opus-decoder');
    wasm = new OggOpusDecoder();
    await wasm.ready;
  }
  try {
    const { channelData, samplesDecoded, sampleRate } = await wasm.decodeFile(u8);
    if (!samplesDecoded) throw new Error('The track file is damaged.');
    const buf = ctx.createBuffer(channelData.length, samplesDecoded, sampleRate);
    channelData.forEach((d, i) => buf.copyToChannel(d, i));
    return buf;
  } finally {
    await wasm.reset();
  }
}

/** The packets of an Ogg file, in order. The first two are the header and the tags. */
export function oggPackets(u8) {
  const packets = [];
  let cur = [], o = 0;
  while (o + 27 <= u8.length && u8[o] === 0x4f && u8[o + 1] === 0x67 && u8[o + 2] === 0x67 && u8[o + 3] === 0x53) {
    const n = u8[o + 26];
    let p = o + 27 + n;
    for (let i = 0; i < n; i++) {
      const len = u8[o + 27 + i];
      cur.push(u8.subarray(p, p + len)); p += len;
      if (len < 255) {
        const size = cur.reduce((a, c) => a + c.length, 0), pk = new Uint8Array(size);
        let q = 0; for (const c of cur) { pk.set(c, q); q += c.length; }
        packets.push(pk); cur = [];
      }
    }
    o = p;
  }
  return packets;
}

async function decodeWithWebCodecs(ctx, u8) {
  const [head, , ...audio] = oggPackets(u8);
  if (!head || head.length < 19) throw new Error('The track file is damaged.');
  const channels = head[9], preSkip = head[10] | (head[11] << 8);
  const chunks = [];
  let failed = null;
  const dec = new AudioDecoder({ output: (d) => { chunks.push(d); }, error: (e) => { failed = e; } });
  dec.configure({ codec: 'opus', sampleRate: 48000, numberOfChannels: channels, description: head });
  audio.forEach((p, i) => dec.decode(new EncodedAudioChunk({ type: 'key', timestamp: i * 20000, duration: 20000, data: p })));
  await dec.flush(); dec.close();
  if (failed) throw failed;
  const total = chunks.reduce((a, c) => a + c.numberOfFrames, 0), len = Math.max(1, total - preSkip);
  const buf = ctx.createBuffer(channels, len, 48000);
  let at = -preSkip;
  for (const c of chunks) {
    for (let ch = 0; ch < channels; ch++) {
      const tmp = new Float32Array(c.numberOfFrames);
      c.copyTo(tmp, { planeIndex: ch, format: 'f32-planar' });
      const dst = buf.getChannelData(ch), from = Math.max(0, -at);
      if (from < tmp.length) dst.set(tmp.subarray(from, Math.min(tmp.length, len - Math.max(0, at))), Math.max(0, at));
    }
    at += c.numberOfFrames; c.close();
  }
  return buf;
}
