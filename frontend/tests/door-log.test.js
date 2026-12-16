import test from "node:test";
import assert from "node:assert/strict";
import { onRequest } from "../functions/api/door-evidence.js";

test("log Laravel hanya tersedia untuk pintu dan referensi yang diminta", async () => {
  const ref = crypto.randomUUID();
  const env = {SEYVEN_DOOR_KEYS:JSON.stringify({6:"fixture"}),SEYVEN_LOG:{
    withSession:()=>({prepare:sql=>({bind:(door,...refs)=>({all:async()=>{
      assert.match(sql,/door_id=\?/);
      assert.equal(door,6);
      assert.deepEqual(refs,[ref]);
      return {results:[]};
    }})})})
  }};
  const lookup = (door,key) => onRequest({env,request:new Request("https://campus.test/api/door-evidence",{
    method:"POST", headers:{"X-Seyven-Door":door,"X-API-Key":key},body:JSON.stringify({refs:[ref]})
  })});
  assert.equal((await lookup("6","other")).status,403);
  assert.equal((await lookup("7","fixture")).status,403);
  assert.equal((await lookup("6","fixture")).status,200);
});
